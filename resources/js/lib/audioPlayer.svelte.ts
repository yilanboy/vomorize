import { on } from 'svelte/events';

/**
 * Pure Web Audio API Audio Player & Preloader.
 * Preloads and decodes audio files from Cloudflare R2 into RAM for instantaneous (0ms) playback.
 */

export type PlayResult = 'ended' | 'stopped' | 'failed';

export interface PlayOptions {
    /**
     * Avoid waiting indefinitely for a user gesture or hung network request
     * when playing automatically (e.g., on card mount).
     */
    autoPlay?: boolean;
}

const IDLE_SUSPEND_DELAY_MS = 5_000;
const AUTO_PLAY_RESUME_TIMEOUT_MS = 300;
const AUTO_PLAY_FETCH_TIMEOUT_MS = 3_000;
const MAX_BUFFER_CACHE_SIZE = 50;
// Default volume: 0.8 = 80% volume, 1 = original volume
const DEFAULT_VOLUME = 0.8;

let audioContext: AudioContext | null = null;
let activeSource: AudioBufferSourceNode | null = null;
let activeResolve: ((result: PlayResult) => void) | null = null;
let masterGain: GainNode | null = null;
let playGeneration = 0;
let pendingPlays = 0;
let idleSuspendTimer: ReturnType<typeof setTimeout> | null = null;
let removeUnlockListeners = (): void => {};
const bufferCache = new Map<string, AudioBuffer>();
const inFlightFetches = new Map<string, Promise<AudioBuffer | null>>();

let currentPlayingId = $state<string | null>(null);
let volume = $state(DEFAULT_VOLUME);

function isAudioActive(): boolean {
    return activeSource !== null || pendingPlays > 0;
}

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
): Promise<T> {
    let timeoutId: ReturnType<typeof setTimeout> | null = null;

    return Promise.race([
        promise,
        new Promise<T>((resolve) => {
            timeoutId = setTimeout(() => resolve(fallback), timeoutMs);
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

    // Refresh LRU recency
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
    if (audioContext && audioContext.state === 'running' && !isAudioActive()) {
        audioContext.suspend().catch(() => {});
    }
}

function scheduleIdleSuspend(): void {
    clearIdleSuspend();
    if (!audioContext || isAudioActive()) {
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

function finishActivePlayback(result: PlayResult): void {
    const resolve = activeResolve;
    activeResolve = null;

    if (activeSource) {
        activeSource.onended = null;
        try {
            activeSource.stop();
        } catch {
            // Ignore if already stopped
        }
        try {
            activeSource.disconnect();
        } catch {
            // Ignore disconnect errors
        }
        activeSource = null;
    }

    currentPlayingId = null;

    if (!isAudioActive()) {
        scheduleIdleSuspend();
    }

    resolve?.(result);
}

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined' || !window.AudioContext) {
        return null;
    }

    if (!audioContext || audioContext.state === 'closed') {
        audioContext = new window.AudioContext();
        audioContext.onstatechange = () => {
            if (
                audioContext &&
                (audioContext.state as string) === 'interrupted' &&
                (activeSource !== null || activeResolve !== null)
            ) {
                playGeneration += 1;
                finishActivePlayback('failed');
            }
        };

        masterGain = audioContext.createGain();
        masterGain.gain.value = volume;
        masterGain.connect(audioContext.destination);

        if (audioContext.state === 'running') {
            removeUnlockListeners();
            if (!isAudioActive()) {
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
    if (context.state === 'suspended') {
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

async function fetchAndDecode(url: string): Promise<AudioBuffer | null> {
    const cached = getCachedBuffer(url);
    if (cached) {
        return cached;
    }

    const inFlight = inFlightFetches.get(url);
    if (inFlight) {
        return inFlight;
    }

    const fetchPromise = (async (): Promise<AudioBuffer | null> => {
        try {
            const response = await fetch(url, { mode: 'cors' });
            if (!response.ok) {
                return null;
            }

            const arrayBuffer = await response.arrayBuffer();
            const context = getAudioContext();
            if (!context) {
                return null;
            }

            const audioBuffer = await context.decodeAudioData(arrayBuffer);
            cacheBuffer(url, audioBuffer);

            return audioBuffer;
        } catch {
            return null;
        } finally {
            inFlightFetches.delete(url);
        }
    })();

    inFlightFetches.set(url, fetchPromise);

    return fetchPromise;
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

    get volume(): number {
        return volume;
    },

    setVolume(value: number): void {
        if (!Number.isFinite(value)) {
            return;
        }

        volume = Math.min(1, Math.max(0, value));

        if (masterGain && audioContext) {
            masterGain.gain.setTargetAtTime(
                volume,
                audioContext.currentTime,
                0.01,
            );
        }
    },

    /**
     * Preload and decode a list of audio URLs into memory.
     */
    async preload(urls: string[]): Promise<void> {
        if (typeof window === 'undefined' || urls.length === 0) {
            return;
        }

        const uniqueUrls = [...new Set(urls.filter(Boolean))];
        if (uniqueUrls.length === 0) {
            return;
        }

        await Promise.allSettled(uniqueUrls.map((url) => fetchAndDecode(url)));
    },

    /**
     * Play an audio URL with exclusive single-playback semantics.
     * Stops any currently playing audio immediately and resolves once this playback
     * ends naturally, is stopped/superseded, or fails to start.
     */
    play(url: string, id: string, options?: PlayOptions): Promise<PlayResult> {
        const autoPlay = options?.autoPlay ?? false;
        pendingPlays += 1;
        clearIdleSuspend();

        let settled = false;
        let resolvePlayback!: (result: PlayResult) => void;
        const completion = new Promise<PlayResult>((resolve) => {
            resolvePlayback = (result: PlayResult) => {
                if (settled) {
                    return;
                }
                settled = true;
                if (activeResolve === resolvePlayback) {
                    activeResolve = null;
                }
                resolve(result);
            };
        });

        void (async () => {
            let started = false;
            let failureResult: PlayResult = 'failed';

            try {
                playGeneration += 1;
                finishActivePlayback('stopped');
                const generation = ++playGeneration;
                activeResolve = resolvePlayback;

                const context = getAudioContext();
                if (!context) {
                    return;
                }

                const resumed = await ensureResumed(context, autoPlay);
                if (generation !== playGeneration) {
                    failureResult = 'stopped';
                    return;
                }
                if (!resumed) {
                    return;
                }

                const cached = getCachedBuffer(url);
                const buffer =
                    cached ??
                    (autoPlay
                        ? await raceWithTimeout(
                              fetchAndDecode(url),
                              AUTO_PLAY_FETCH_TIMEOUT_MS,
                              null,
                          )
                        : await fetchAndDecode(url));

                if (generation !== playGeneration) {
                    failureResult = 'stopped';
                    return;
                }
                if (!buffer) {
                    return;
                }

                const source = context.createBufferSource();
                source.buffer = buffer;
                source.connect(masterGain ?? context.destination);

                currentPlayingId = id;
                activeSource = source;

                source.onended = () => {
                    try {
                        source.disconnect();
                    } catch {
                        // Ignore disconnect errors
                    }
                    if (activeSource === source) {
                        activeSource = null;
                        currentPlayingId = null;
                        scheduleIdleSuspend();
                        resolvePlayback('ended');
                    }
                };

                try {
                    source.start(0);
                    started = true;
                } catch {
                    if (activeSource === source) {
                        activeSource = null;
                        currentPlayingId = null;
                    }
                }
            } finally {
                pendingPlays -= 1;
                if (!isAudioActive()) {
                    scheduleIdleSuspend();
                }
                if (!started) {
                    resolvePlayback(failureResult);
                }
            }
        })();

        return completion;
    },

    /**
     * Immediately stop active playback.
     */
    stop(): void {
        playGeneration += 1;
        finishActivePlayback('stopped');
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
                    removeUnlockListeners();
                    if (!isAudioActive()) {
                        scheduleIdleSuspend();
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
