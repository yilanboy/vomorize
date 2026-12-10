import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import type { PlayResult } from '@/lib/audioPlayer.svelte';

interface MockBufferSource {
    buffer: AudioBuffer | null;
    onended: (() => void) | null;
    connect: ReturnType<typeof vi.fn>;
    start: ReturnType<typeof vi.fn>;
    stop: ReturnType<typeof vi.fn>;
    disconnect: ReturnType<typeof vi.fn>;
}

interface MockAudioContextInstance {
    state: AudioContextState | 'interrupted';
    currentTime: number;
    destination: AudioDestinationNode;
    onstatechange: (() => void) | null;
    resume: ReturnType<typeof vi.fn<() => Promise<void>>>;
    suspend: ReturnType<typeof vi.fn<() => Promise<void>>>;
    createGain: ReturnType<typeof vi.fn>;
    decodeAudioData: ReturnType<typeof vi.fn>;
    createBufferSource: ReturnType<typeof vi.fn<() => MockBufferSource>>;
}

type ListenerEntry = {
    handler: EventListenerOrEventListenerObject;
    capture: boolean;
};

function createRng(seed: number): () => number {
    let state = seed >>> 0;

    return () => {
        state = (1664525 * state + 1013904223) >>> 0;
        return state / 0x100000000;
    };
}

function createEventTargetMock() {
    const listeners = new Map<string, ListenerEntry[]>();

    const normalizeCapture = (
        options?: boolean | AddEventListenerOptions,
    ): boolean => {
        if (typeof options === 'boolean') {
            return options;
        }
        return Boolean(options?.capture);
    };

    const addEventListener = vi.fn(
        (
            type: string,
            handler: EventListenerOrEventListenerObject,
            options?: boolean | AddEventListenerOptions,
        ) => {
            const list = listeners.get(type) ?? [];
            list.push({ handler, capture: normalizeCapture(options) });
            listeners.set(type, list);
        },
    );

    const removeEventListener = vi.fn(
        (
            type: string,
            handler: EventListenerOrEventListenerObject,
            options?: boolean | AddEventListenerOptions,
        ) => {
            const capture = normalizeCapture(options);
            const list = listeners.get(type) ?? [];
            listeners.set(
                type,
                list.filter(
                    (entry) =>
                        entry.handler !== handler || entry.capture !== capture,
                ),
            );
        },
    );

    const dispatch = (type: string) => {
        const list = [...(listeners.get(type) ?? [])];
        const event = {
            type,
            target: null,
            composedPath: () => [],
        } as unknown as Event;
        for (const entry of list) {
            if (typeof entry.handler === 'function') {
                entry.handler(event);
            } else {
                entry.handler.handleEvent(event);
            }
        }
    };

    const count = (type: string) => (listeners.get(type) ?? []).length;

    return { addEventListener, removeEventListener, dispatch, count };
}

function setupEnvironment(initialState: AudioContextState = 'running') {
    const windowTarget = createEventTargetMock();
    const documentTarget = createEventTargetMock();
    const createdContexts: MockAudioContextInstance[] = [];
    const createdSources: MockBufferSource[] = [];

    class MockAudioContext implements MockAudioContextInstance {
        state: AudioContextState | 'interrupted' = initialState;
        currentTime = 0;
        destination = {} as AudioDestinationNode;
        onstatechange: (() => void) | null = null;

        resume = vi.fn(async () => {
            this.state = 'running';
        });

        suspend = vi.fn(async () => {
            this.state = 'suspended';
        });

        createGain = vi.fn(() => ({
            gain: {
                value: 1,
                setTargetAtTime: vi.fn(),
            },
            connect: vi.fn(),
        }));

        decodeAudioData = vi.fn(async () => ({}) as AudioBuffer);

        createBufferSource = vi.fn(() => {
            const source: MockBufferSource = {
                buffer: null,
                onended: null,
                connect: vi.fn(),
                start: vi.fn(),
                stop: vi.fn(),
                disconnect: vi.fn(),
            };
            createdSources.push(source);
            return source;
        });

        constructor() {
            createdContexts.push(this);
        }
    }

    const mockWindow = {
        AudioContext: MockAudioContext,
        addEventListener: windowTarget.addEventListener,
        removeEventListener: windowTarget.removeEventListener,
    };

    const mockDocument = {
        hidden: false,
        addEventListener: documentTarget.addEventListener,
        removeEventListener: documentTarget.removeEventListener,
    };

    const fetchMock = vi.fn(async () => ({
        ok: true,
        arrayBuffer: async () => new ArrayBuffer(8),
    }));

    vi.stubGlobal('window', mockWindow);
    vi.stubGlobal('document', mockDocument);
    vi.stubGlobal('fetch', fetchMock);

    return {
        windowTarget,
        documentTarget,
        mockDocument,
        fetchMock,
        createdContexts,
        createdSources,
    };
}

async function flushMicrotasks(rounds = 24): Promise<void> {
    for (let i = 0; i < rounds; i++) {
        await Promise.resolve();
    }
}

describe('audioPlayer idle AudioContext lifecycle', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.resetModules();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.clearAllMocks();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('suspends AudioContext 5s after onended and cancels pending suspend when another play starts', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const firstPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();

        expect(env.createdContexts).toHaveLength(1);
        const context = env.createdContexts[0];
        const firstSource = env.createdSources[0];

        firstSource.onended?.();
        expect(await firstPlay).toBe('ended');
        expect(firstSource.disconnect).toHaveBeenCalledTimes(1);
        expect(context.suspend).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(4_999);
        expect(context.suspend).not.toHaveBeenCalled();

        const secondPlay = audioPlayer.play(
            'https://example.com/word-2.mp3',
            'word-2',
        );
        await flushMicrotasks();
        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).not.toHaveBeenCalled();

        const secondSource = env.createdSources[1];
        secondSource.onended?.();
        expect(await secondPlay).toBe('ended');

        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');
    });

    it('suspends immediately on visibilitychange when idle and defers until onended if playing', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const firstPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();
        const context = env.createdContexts[0];
        const source = env.createdSources[0];

        env.mockDocument.hidden = true;
        env.documentTarget.dispatch('visibilitychange');
        expect(context.suspend).not.toHaveBeenCalled();

        source.onended?.();
        expect(await firstPlay).toBe('ended');
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');

        // Re-start while visible, finish, then hide while idle
        env.mockDocument.hidden = false;
        const secondPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();
        env.createdSources[1].onended?.();
        expect(await secondPlay).toBe('ended');
        expect(context.suspend).toHaveBeenCalledTimes(1);

        env.mockDocument.hidden = true;
        env.documentTarget.dispatch('visibilitychange');
        expect(context.suspend).toHaveBeenCalledTimes(2);
    });

    it('unlocks once on user gesture, suspends 5s after idle unlock, and does not re-resume later', async () => {
        const env = setupEnvironment('suspended');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        expect(env.windowTarget.count('pointerdown')).toBe(1);
        expect(env.windowTarget.count('keydown')).toBe(1);

        await audioPlayer.preload(['https://example.com/word-1.mp3']);
        const context = env.createdContexts[0];
        expect(context.state).toBe('suspended');

        env.windowTarget.dispatch('pointerdown');
        await vi.waitFor(() => {
            expect(context.resume).toHaveBeenCalledTimes(1);
        });

        expect(env.windowTarget.count('pointerdown')).toBe(0);
        expect(env.windowTarget.count('keydown')).toBe(0);

        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');

        env.windowTarget.dispatch('pointerdown');
        env.windowTarget.dispatch('keydown');
        await Promise.resolve();
        expect(context.resume).toHaveBeenCalledTimes(1);
    });

    it('suspends newly created running AudioContext 5s after preload and avoids creating one when fetch fails', async () => {
        const envFail = setupEnvironment('running');
        envFail.fetchMock.mockResolvedValue({
            ok: false,
            arrayBuffer: async () => new ArrayBuffer(0),
        });

        const { audioPlayer: playerFail } =
            await import('@/lib/audioPlayer.svelte');
        await playerFail.preload(['https://example.com/missing.mp3']);
        expect(envFail.createdContexts).toHaveLength(0);

        vi.resetModules();

        const envOk = setupEnvironment('running');
        const { audioPlayer: playerOk } =
            await import('@/lib/audioPlayer.svelte');
        await playerOk.preload(['https://example.com/word-1.mp3']);

        expect(envOk.createdContexts).toHaveLength(1);
        const context = envOk.createdContexts[0];
        expect(context.suspend).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');
    });

    it('does not clear currentPlayingId when a stale source onended fires after replaying the same id', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const firstPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();
        const firstSource = env.createdSources[0];
        const staleOnEnded = firstSource.onended;
        expect(audioPlayer.currentPlayingId).toBe('word-1');

        const secondPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();
        const secondSource = env.createdSources[1];
        expect(await firstPlay).toBe('stopped');
        expect(firstSource.onended).toBeNull();
        expect(audioPlayer.currentPlayingId).toBe('word-1');

        staleOnEnded?.();
        expect(audioPlayer.currentPlayingId).toBe('word-1');
        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        secondSource.onended?.();
        expect(await secondPlay).toBe('ended');
        expect(audioPlayer.currentPlayingId).toBeNull();
    });
});

describe('audioPlayer PlayResult contract, timeouts, LRU & interruption handling', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.resetModules();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.clearAllMocks();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('resolves to stopped immediately when stop() is called during a hung fetch', async () => {
        const env = setupEnvironment('running');
        const deferredFetch = Promise.withResolvers<{
            ok: boolean;
            arrayBuffer: () => Promise<ArrayBuffer>;
        }>();
        env.fetchMock.mockImplementationOnce(() => deferredFetch.promise);

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const playPromise = audioPlayer.play(
            'https://example.com/slow.mp3',
            'word-slow',
            { autoPlay: true },
        );

        audioPlayer.stop();
        expect(await playPromise).toBe('stopped');

        deferredFetch.resolve({
            ok: true,
            arrayBuffer: async () => new ArrayBuffer(8),
        });
        await flushMicrotasks();
        expect(audioPlayer.currentPlayingId).toBeNull();
    });

    it('resolves to failed after timeout when autoPlay fetch hangs on a slow network', async () => {
        const env = setupEnvironment('running');
        env.fetchMock.mockImplementationOnce(() => new Promise(() => {}));

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const playPromise = audioPlayer.play(
            'https://example.com/hung.mp3',
            'word-hung',
            { autoPlay: true },
        );

        await vi.advanceTimersByTimeAsync(3_000);
        expect(await playPromise).toBe('failed');
        expect(audioPlayer.currentPlayingId).toBeNull();
        expect(env.createdSources).toHaveLength(0);
    });

    it('aborts autoPlay immediately when AudioContext is suspended without user activation', async () => {
        const env = setupEnvironment('suspended');
        vi.stubGlobal('navigator', {
            userActivation: { hasBeenActive: false },
        });

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const result = await audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
            { autoPlay: true },
        );

        expect(result).toBe('failed');
        expect(env.createdContexts[0].resume).not.toHaveBeenCalled();
        expect(env.createdSources).toHaveLength(0);
    });

    it('aborts autoPlay after 300ms when suspended AudioContext resume hangs', async () => {
        const env = setupEnvironment('suspended');
        vi.stubGlobal('navigator', {});

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        await audioPlayer.preload(['https://example.com/word-1.mp3']);
        env.createdContexts[0].resume.mockImplementation(
            () => new Promise(() => {}),
        );

        const playPromise = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
            { autoPlay: true },
        );

        await vi.advanceTimersByTimeAsync(300);
        expect(await playPromise).toBe('failed');
        expect(env.createdSources).toHaveLength(0);
    });

    it('clears active playback and resolves to failed when AudioContext enters interrupted state', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const playPromise = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
            { autoPlay: true },
        );
        await flushMicrotasks();

        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        const context = env.createdContexts[0];
        context.state = 'interrupted';
        context.onstatechange?.();

        expect(await playPromise).toBe('failed');
        expect(audioPlayer.currentPlayingId).toBeNull();
    });

    it('evicts least-recently-used buffers when exceeding cache capacity', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        for (let i = 1; i <= 50; i++) {
            await audioPlayer.preload([`https://example.com/word-${i}.mp3`]);
        }
        expect(audioPlayer.cacheSize).toBe(50);

        // Touch word-1 so word-2 becomes the oldest entry
        const touchPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();
        env.createdSources[0].onended?.();
        expect(await touchPlay).toBe('ended');
        expect(env.fetchMock).toHaveBeenCalledTimes(50);

        // Add word-51 -> should evict word-2, NOT word-1
        await audioPlayer.preload(['https://example.com/word-51.mp3']);
        expect(audioPlayer.cacheSize).toBe(50);
        expect(env.fetchMock).toHaveBeenCalledTimes(51);

        // word-1 is still cached (no new fetch)
        await audioPlayer.preload(['https://example.com/word-1.mp3']);
        expect(env.fetchMock).toHaveBeenCalledTimes(51);

        // word-2 was evicted (triggers a fetch)
        await audioPlayer.preload(['https://example.com/word-2.mp3']);
        expect(env.fetchMock).toHaveBeenCalledTimes(52);
    });
});

describe('audioPlayer property tests (randomized command sequences)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.resetModules();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.clearAllMocks();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('preserves single-playback, settlement, idle-suspend, and LRU invariants across random command sequences', async () => {
        const urlPool = Array.from(
            { length: 65 },
            (_, i) => `https://example.com/prop-${i}.mp3`,
        );

        for (let seed = 1; seed <= 30; seed++) {
            vi.resetModules();
            vi.clearAllMocks();
            const env = setupEnvironment('running');
            const { audioPlayer } = await import('@/lib/audioPlayer.svelte');
            const rand = createRng(seed * 7919);

            interface TrackedPlay {
                id: string;
                promise: Promise<PlayResult>;
                settledCount: number;
                result: PlayResult | null;
                sourceIndex: number;
                staleOnEnded: (() => void) | null;
            }

            const history: TrackedPlay[] = [];
            let activeId: string | null = null;
            let activeSourceIndex: number | null = null;

            for (let step = 0; step < 35; step++) {
                const action = Math.floor(rand() * 6);

                if (action === 0 || action === 1) {
                    // Play (normal or autoPlay)
                    const urlIndex = Math.floor(rand() * urlPool.length);
                    const id = `id-${urlIndex}`;
                    const prevSourcesLen = env.createdSources.length;
                    activeId = null;
                    activeSourceIndex = null;
                    const promise = audioPlayer.play(urlPool[urlIndex], id, {
                        autoPlay: action === 1,
                    });
                    const record: TrackedPlay = {
                        id,
                        promise,
                        settledCount: 0,
                        result: null,
                        sourceIndex: -1,
                        staleOnEnded: null,
                    };
                    void promise.then((res) => {
                        record.settledCount += 1;
                        record.result = res;
                    });
                    history.push(record);

                    await flushMicrotasks();

                    if (env.createdSources.length > prevSourcesLen) {
                        const newIdx = env.createdSources.length - 1;
                        record.sourceIndex = newIdx;
                        record.staleOnEnded =
                            env.createdSources[newIdx].onended;
                        activeId = id;
                        activeSourceIndex = newIdx;
                    }
                } else if (action === 2) {
                    // Stop
                    audioPlayer.stop();
                    activeId = null;
                    activeSourceIndex = null;
                    await flushMicrotasks();
                } else if (action === 3 && history.length > 0) {
                    // Fire onended on a random historical source (possibly stale!)
                    const target = history[Math.floor(rand() * history.length)];
                    if (target.sourceIndex >= 0) {
                        const source = env.createdSources[target.sourceIndex];
                        // Simulate either live onended or stale captured callback
                        if (rand() < 0.5) {
                            source.onended?.();
                        } else {
                            target.staleOnEnded?.();
                        }
                        if (target.sourceIndex === activeSourceIndex) {
                            activeId = null;
                            activeSourceIndex = null;
                        }
                        await flushMicrotasks();
                    }
                } else if (action === 4) {
                    // Toggle document visibility
                    env.mockDocument.hidden = !env.mockDocument.hidden;
                    env.documentTarget.dispatch('visibilitychange');
                    await flushMicrotasks();
                } else {
                    // Advance idle timer
                    const ms = rand() < 0.5 ? 2_500 : 5_000;
                    await vi.advanceTimersByTimeAsync(ms);
                    await flushMicrotasks();
                }

                // Invariant 1: currentPlayingId always matches our reference model
                expect(audioPlayer.currentPlayingId).toBe(activeId);

                // Invariant 2: cache never exceeds max LRU capacity
                expect(audioPlayer.cacheSize).toBeLessThanOrEqual(50);

                // Invariant 3: if audio is active, context must not be suspended
                if (activeId !== null && env.createdContexts.length > 0) {
                    expect(env.createdContexts[0].state).toBe('running');
                }
            }

            // Cleanup: stop any remaining active playback and verify idle suspend + exact-once settlement
            audioPlayer.stop();
            await flushMicrotasks();
            await vi.advanceTimersByTimeAsync(5_000);
            await flushMicrotasks();

            if (env.createdContexts.length > 0) {
                expect(env.createdContexts[0].state).toBe('suspended');
            }

            for (const entry of history) {
                expect(entry.settledCount).toBe(1);
                expect(['ended', 'stopped', 'failed']).toContain(entry.result);
            }
        }
    });
});
