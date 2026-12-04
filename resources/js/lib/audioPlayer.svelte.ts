import { on } from 'svelte/events';

/**
 * Pure Web Audio API Audio Player & Preloader.
 * Preloads and decodes audio files from Cloudflare R2 into RAM for instantaneous (0ms) playback.
 */

const IDLE_SUSPEND_DELAY_MS = 5_000;
// Default volume: 0.8 = 80% volume, 1 = original volume
const DEFAULT_VOLUME = 0.8;

let audioContext: AudioContext | null = null;
let activeSource: AudioBufferSourceNode | null = null;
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

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined' || !window.AudioContext) {
        return null;
    }

    if (!audioContext || audioContext.state === 'closed') {
        audioContext = new window.AudioContext();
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

async function ensureResumed(context: AudioContext): Promise<void> {
    if (context.state === 'suspended') {
        try {
            await context.resume();
        } catch {
            // Ignore resume failure
        }
    }

    if (context.state === 'running') {
        removeUnlockListeners();
    }
}

async function fetchAndDecode(url: string): Promise<AudioBuffer | null> {
    const cached = bufferCache.get(url);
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
            bufferCache.set(url, audioBuffer);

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

        // Concurrently fetch and decode all target audio files
        await Promise.allSettled(urls.map((url) => fetchAndDecode(url)));
    },

    /**
     * Play an audio URL with exclusive single-playback semantics.
     * Stops any currently playing audio immediately.
     */
    async play(url: string, id: string): Promise<void> {
        pendingPlays += 1;
        clearIdleSuspend();

        try {
            audioPlayer.stop();
            const generation = ++playGeneration;

            const context = getAudioContext();
            if (!context) {
                return;
            }

            await ensureResumed(context);
            if (generation !== playGeneration) {
                return;
            }

            const buffer = bufferCache.get(url) || (await fetchAndDecode(url));
            if (!buffer || generation !== playGeneration) {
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
                }
            };

            try {
                source.start(0);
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
        }
    },

    /**
     * Immediately stop active playback.
     */
    stop(): void {
        playGeneration += 1;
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
