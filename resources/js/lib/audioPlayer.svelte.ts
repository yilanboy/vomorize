import { on } from 'svelte/events';

/**
 * Pure Web Audio API Audio Player & Preloader.
 * Decodes audio files into an in-memory LRU cache for synchronous 0ms playback.
 */

export type PlayResult = 'ended' | 'stopped' | 'failed';

export interface PlayOptions {
    /**
     * Avoid waiting indefinitely for a user gesture or hung network request
     * when playing automatically (e.g., on card mount).
     */
    autoPlay?: boolean;
}

interface ActivePlayback {
    source: AudioBufferSourceNode | null;
    settle: (result: PlayResult) => void;
}

const IDLE_SUSPEND_DELAY_MS = 5_000;
const AUTO_PLAY_RESUME_TIMEOUT_MS = 300;
const AUTO_PLAY_FETCH_TIMEOUT_MS = 3_000;
const FETCH_TIMEOUT_MS = 10_000;
const MAX_BUFFER_CACHE_SIZE = 50;
const PRELOAD_CONCURRENCY = 4;

let audioContext: AudioContext | null = null;
let active: ActivePlayback | null = null;
let idleSuspendTimer: ReturnType<typeof setTimeout> | null = null;
let removeUnlockListeners = (): void => {};
const bufferCache = new Map<string, AudioBuffer>();
const inFlightFetches = new Map<string, Promise<AudioBuffer | null>>();

let currentPlayingId = $state<string | null>(null);

function isAutoPlayBlockedByActivation(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const userActivation = (
        navigator as Navigator & {
            userActivation?: { hasBeenActive: boolean };
        }
    ).userActivation;

    return userActivation !== undefined && !userActivation.hasBeenActive;
}

function raceWithTimeout<T>(
    promise: Promise<T>,
    timeoutMs: number,
    fallback: T,
    onTimeout?: () => void,
): Promise<T> {
    let timeoutId: ReturnType<typeof setTimeout> | null = null;

    return Promise.race([
        promise,
        new Promise<T>((resolve) => {
            timeoutId = setTimeout(() => {
                onTimeout?.();
                resolve(fallback);
            }, timeoutMs);
        }),
    ]).finally(() => {
        if (timeoutId !== null) {
            clearTimeout(timeoutId);
        }
    });
}

function getCachedBuffer(url: string): AudioBuffer | undefined {
    const cached = bufferCache.get(url);
    if (!cached) {
        return undefined;
    }

    bufferCache.delete(url);
    bufferCache.set(url, cached);

    return cached;
}

function cacheBuffer(url: string, buffer: AudioBuffer): void {
    if (bufferCache.has(url)) {
        bufferCache.delete(url);
    } else if (bufferCache.size >= MAX_BUFFER_CACHE_SIZE) {
        const oldestKey = bufferCache.keys().next().value;
        if (oldestKey !== undefined) {
            bufferCache.delete(oldestKey);
        }
    }

    bufferCache.set(url, buffer);
}

function clearIdleSuspend(): void {
    if (idleSuspendTimer !== null) {
        clearTimeout(idleSuspendTimer);
        idleSuspendTimer = null;
    }
}

function suspendIfIdle(): void {
    clearIdleSuspend();
    if (audioContext && audioContext.state === 'running' && active === null) {
        audioContext.suspend().catch(() => {});
    }
}

function scheduleIdleSuspend(): void {
    clearIdleSuspend();
    if (!audioContext || audioContext.state === 'closed' || active !== null) {
        return;
    }

    if (typeof document !== 'undefined' && document.hidden) {
        suspendIfIdle();
        return;
    }

    idleSuspendTimer = setTimeout(() => {
        idleSuspendTimer = null;
        suspendIfIdle();
    }, IDLE_SUSPEND_DELAY_MS);
}

function disconnectSafely(source: AudioBufferSourceNode): void {
    try {
        source.disconnect();
    } catch {
        // Ignore disconnect errors
    }
}

function cleanupSource(target: ActivePlayback, stopNode: boolean): void {
    const source = target.source;
    if (!source) {
        return;
    }

    target.source = null;
    source.onended = null;

    if (stopNode) {
        try {
            source.stop();
        } catch {
            // Ignore if already stopped
        }
    }

    disconnectSafely(source);
}

function finishPlayback(target: ActivePlayback, result: PlayResult): void {
    if (active !== target) {
        return;
    }

    active = null;
    currentPlayingId = null;
    cleanupSource(target, result !== 'ended');
    scheduleIdleSuspend();
    target.settle(result);
}

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined' || !window.AudioContext) {
        return null;
    }

    if (!audioContext || audioContext.state === 'closed') {
        const ctx = new window.AudioContext();
        audioContext = ctx;
        ctx.onstatechange = () => {
            if (
                audioContext === ctx &&
                active !== null &&
                ((ctx.state as string) === 'interrupted' ||
                    ctx.state === 'closed')
            ) {
                finishPlayback(active, 'failed');
            }
        };

        if (ctx.state === 'running') {
            removeUnlockListeners();
            if (active === null) {
                scheduleIdleSuspend();
            }
        }
    }

    return audioContext;
}

async function ensureResumed(
    context: AudioContext,
    autoPlay = false,
): Promise<boolean> {
    if (
        context.state === 'suspended' ||
        (context.state as string) === 'interrupted'
    ) {
        if (autoPlay && isAutoPlayBlockedByActivation()) {
            return false;
        }

        try {
            if (autoPlay) {
                await raceWithTimeout(
                    context.resume(),
                    AUTO_PLAY_RESUME_TIMEOUT_MS,
                    undefined,
                );
            } else {
                await context.resume();
            }
        } catch {
            // Ignore resume failure
        }
    }

    if (context.state === 'running') {
        removeUnlockListeners();
        return true;
    }

    return false;
}

function fetchAndDecode(
    url: string,
    timeoutMs = FETCH_TIMEOUT_MS,
): Promise<AudioBuffer | null> {
    const cached = getCachedBuffer(url);
    if (cached) {
        return Promise.resolve(cached);
    }

    const existing = inFlightFetches.get(url);
    if (existing) {
        return timeoutMs < FETCH_TIMEOUT_MS
            ? raceWithTimeout(existing, timeoutMs, null)
            : existing;
    }

    const controller =
        typeof AbortController !== 'undefined' ? new AbortController() : null;
    let timedOut = false;

    const task = (async (): Promise<AudioBuffer | null> => {
        try {
            const response = await fetch(url, {
                mode: 'cors',
                signal: controller?.signal,
            });
            if (timedOut || !response.ok) {
                return null;
            }

            const arrayBuffer = await response.arrayBuffer();
            if (timedOut) {
                return null;
            }

            const context = getAudioContext();
            if (!context) {
                return null;
            }

            const audioBuffer = await context.decodeAudioData(arrayBuffer);
            if (timedOut) {
                return null;
            }

            cacheBuffer(url, audioBuffer);
            return audioBuffer;
        } catch {
            return null;
        }
    })();

    const bounded = raceWithTimeout(task, timeoutMs, null, () => {
        timedOut = true;
        controller?.abort();
    }).finally(() => {
        if (inFlightFetches.get(url) === bounded) {
            inFlightFetches.delete(url);
        }
    });

    inFlightFetches.set(url, bounded);

    return bounded;
}

function startSource(
    context: AudioContext,
    buffer: AudioBuffer,
    id: string,
    playback: ActivePlayback,
): void {
    if (active !== playback) {
        return;
    }

    if (context.state !== 'running') {
        finishPlayback(playback, 'failed');
        return;
    }

    const source = context.createBufferSource();
    source.buffer = buffer;
    source.connect(context.destination);

    try {
        source.start(0);
    } catch {
        disconnectSafely(source);
        finishPlayback(playback, 'failed');
        return;
    }

    playback.source = source;
    currentPlayingId = id;
    source.onended = () => {
        if (active === playback) {
            finishPlayback(playback, 'ended');
            return;
        }

        disconnectSafely(source);
    };
}

async function playAsync(
    context: AudioContext,
    url: string,
    id: string,
    autoPlay: boolean,
    playback: ActivePlayback,
): Promise<void> {
    if (context.state !== 'running') {
        const resumed = await ensureResumed(context, autoPlay);
        if (active !== playback) {
            return;
        }
        if (!resumed) {
            finishPlayback(playback, 'failed');
            return;
        }
    }

    const cached = getCachedBuffer(url);
    const buffer =
        cached ??
        (await fetchAndDecode(
            url,
            autoPlay ? AUTO_PLAY_FETCH_TIMEOUT_MS : FETCH_TIMEOUT_MS,
        ));

    if (active !== playback) {
        return;
    }
    if (!buffer) {
        finishPlayback(playback, 'failed');
        return;
    }

    startSource(context, buffer, id, playback);
}

export const audioPlayer = {
    get currentPlayingId(): string | null {
        return currentPlayingId;
    },

    get cacheSize(): number {
        return bufferCache.size;
    },

    isPlaying(id: string): boolean {
        return currentPlayingId === id;
    },

    /**
     * Preload and decode a list of audio URLs into memory.
     */
    async preload(urls: string[]): Promise<void> {
        if (typeof window === 'undefined' || urls.length === 0) {
            return;
        }

        const seen = new Set<string>();
        const toFetch: string[] = [];

        for (const url of urls) {
            if (!url || seen.has(url)) {
                continue;
            }
            seen.add(url);

            if (getCachedBuffer(url)) {
                continue;
            }

            toFetch.push(url);
            if (toFetch.length >= MAX_BUFFER_CACHE_SIZE) {
                break;
            }
        }

        if (toFetch.length === 0) {
            return;
        }

        let nextIndex = 0;
        const workerCount = Math.min(PRELOAD_CONCURRENCY, toFetch.length);
        const workers = Array.from({ length: workerCount }, async () => {
            while (nextIndex < toFetch.length) {
                const url = toFetch[nextIndex++];
                await fetchAndDecode(url);
            }
        });

        await Promise.all(workers);
    },

    /**
     * Play an audio URL with exclusive single-playback semantics.
     * Stops any currently playing audio immediately and resolves once this playback
     * ends naturally, is stopped/superseded, or fails to start.
     */
    play(url: string, id: string, options?: PlayOptions): Promise<PlayResult> {
        const autoPlay = options?.autoPlay ?? false;

        let settle!: (result: PlayResult) => void;
        const completion = new Promise<PlayResult>((resolve) => {
            settle = resolve;
        });

        const playback: ActivePlayback = { source: null, settle };
        const previous = active;
        active = playback;
        currentPlayingId = null;
        clearIdleSuspend();

        if (previous) {
            cleanupSource(previous, true);
            previous.settle('stopped');
        }

        const context = url ? getAudioContext() : null;
        if (!context) {
            finishPlayback(playback, 'failed');
            return completion;
        }

        // Fast path: synchronous 0ms playback when context is running and buffer is cached
        if (context.state === 'running') {
            const cached = getCachedBuffer(url);
            if (cached) {
                startSource(context, cached, id, playback);
                return completion;
            }
        }

        void playAsync(context, url, id, autoPlay, playback);

        return completion;
    },

    /**
     * Immediately stop active playback.
     */
    stop(): void {
        if (active) {
            finishPlayback(active, 'stopped');
        }
    },
};

// One-time gesture unlock for browsers starting AudioContext suspended
if (typeof window !== 'undefined') {
    let unlocking = false;

    const unlockAudio = () => {
        if (!audioContext || unlocking) {
            return;
        }

        if (audioContext.state === 'running') {
            removeUnlockListeners();
            return;
        }

        if (audioContext.state === 'suspended') {
            unlocking = true;
            audioContext
                .resume()
                .then(() => {
                    if (audioContext?.state === 'running') {
                        removeUnlockListeners();
                        if (active === null) {
                            scheduleIdleSuspend();
                        }
                    }
                })
                .catch(() => {})
                .finally(() => {
                    unlocking = false;
                });
        }
    };

    const removePointerUnlock = on(window, 'pointerdown', unlockAudio, {
        passive: true,
        capture: true,
    });
    const removeKeyUnlock = on(window, 'keydown', unlockAudio, {
        passive: true,
        capture: true,
    });

    removeUnlockListeners = (): void => {
        removePointerUnlock();
        removeKeyUnlock();
        removeUnlockListeners = (): void => {};
    };
}

// When user changes tab or minimizes window, suspend audio if idle
if (typeof document !== 'undefined') {
    on(document, 'visibilitychange', () => {
        if (document.hidden) {
            suspendIfIdle();
        }
    });
}
