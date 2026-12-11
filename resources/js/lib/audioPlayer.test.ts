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

    const fetchMock = vi.fn(
        async (_input?: RequestInfo | URL, _init?: RequestInit) => ({
            ok: true,
            arrayBuffer: async () => new ArrayBuffer(8),
        }),
    );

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

describe('audioPlayer counterexamples, sync fast path & bounded preload', () => {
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

    it('CE-1: settles failed on closed AudioContext and creates a fresh context on next play', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const firstPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();

        const firstContext = env.createdContexts[0];
        const firstSource = env.createdSources[0];
        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        firstContext.state = 'closed';
        firstContext.onstatechange?.();

        expect(await firstPlay).toBe('failed');
        expect(audioPlayer.currentPlayingId).toBeNull();
        expect(firstSource.disconnect).toHaveBeenCalledTimes(1);

        const secondPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();

        expect(env.createdContexts).toHaveLength(2);
        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        env.createdSources[1].onended?.();
        expect(await secondPlay).toBe('ended');
    });

    it('CE-2: evicts and aborts hung autoPlay fetch at 3s so manual retry succeeds and idle suspend fires', async () => {
        const env = setupEnvironment('running');
        let capturedSignal: AbortSignal | null | undefined;
        env.fetchMock.mockImplementationOnce(
            (_url?: RequestInfo | URL, init?: RequestInit) => {
                capturedSignal = init?.signal;
                return new Promise(() => {});
            },
        );

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const autoPlayPromise = audioPlayer.play(
            'https://example.com/hung-retry.mp3',
            'word-hung',
            { autoPlay: true },
        );

        await vi.advanceTimersByTimeAsync(3_000);
        expect(await autoPlayPromise).toBe('failed');
        expect(capturedSignal?.aborted).toBe(true);

        // Manual retry of the exact same URL must not join the dead hung promise
        const retryPromise = audioPlayer.play(
            'https://example.com/hung-retry.mp3',
            'word-hung',
        );
        await flushMicrotasks();

        expect(env.fetchMock).toHaveBeenCalledTimes(2);
        expect(audioPlayer.isPlaying('word-hung')).toBe(true);

        env.createdSources[0].onended?.();
        expect(await retryPromise).toBe('ended');

        await vi.advanceTimersByTimeAsync(5_000);
        expect(env.createdContexts[0].suspend).toHaveBeenCalledTimes(1);
    });

    it('CE-2b: times out hung preload fetch at 10s, aborts, and cleans up in-flight state', async () => {
        const env = setupEnvironment('running');
        let capturedSignal: AbortSignal | null | undefined;
        env.fetchMock.mockImplementationOnce(
            (_url?: RequestInfo | URL, init?: RequestInit) => {
                capturedSignal = init?.signal;
                return new Promise(() => {});
            },
        );

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const preloadPromise = audioPlayer.preload([
            'https://example.com/slow-preload.mp3',
        ]);
        await vi.advanceTimersByTimeAsync(10_000);
        await preloadPromise;

        expect(capturedSignal?.aborted).toBe(true);
        expect(audioPlayer.cacheSize).toBe(0);

        // Subsequent preload of the same URL retries cleanly
        await audioPlayer.preload(['https://example.com/slow-preload.mp3']);
        expect(env.fetchMock).toHaveBeenCalledTimes(2);
        expect(audioPlayer.cacheSize).toBe(1);
    });

    it('CE-3: keeps gesture unlock listeners until resume actually reaches running state', async () => {
        const env = setupEnvironment('suspended');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        await audioPlayer.preload(['https://example.com/word-1.mp3']);
        const context = env.createdContexts[0];

        // First gesture: resume() resolves without reaching 'running'
        context.resume.mockImplementationOnce(async () => {
            context.state = 'suspended';
        });

        env.windowTarget.dispatch('pointerdown');
        await flushMicrotasks();

        expect(context.resume).toHaveBeenCalledTimes(1);
        expect(env.windowTarget.count('pointerdown')).toBe(1);
        expect(env.windowTarget.count('keydown')).toBe(1);

        // Second gesture: resume() succeeds and transitions to 'running'
        env.windowTarget.dispatch('keydown');
        await vi.waitFor(() => {
            expect(context.resume).toHaveBeenCalledTimes(2);
        });

        expect(env.windowTarget.count('pointerdown')).toBe(0);
        expect(env.windowTarget.count('keydown')).toBe(0);
    });

    it('CE-4: recovers from iOS interrupted state on subsequent manual play', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const firstPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();

        const context = env.createdContexts[0];
        context.state = 'interrupted';
        context.onstatechange?.();
        expect(await firstPlay).toBe('failed');

        const secondPlay = audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );
        await flushMicrotasks();

        expect(context.resume).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('running');
        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        env.createdSources[1].onended?.();
        expect(await secondPlay).toBe('ended');
    });

    it('CE-5: disconnects source, leaves onended null, and settles failed when source.start throws', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        await audioPlayer.preload(['https://example.com/word-1.mp3']);
        const context = env.createdContexts[0];
        const originalCreate = context.createBufferSource;
        context.createBufferSource.mockImplementationOnce(() => {
            const source = originalCreate();
            source.start.mockImplementationOnce(() => {
                throw new Error('InvalidStateError');
            });
            return source;
        });

        const result = await audioPlayer.play(
            'https://example.com/word-1.mp3',
            'word-1',
        );

        expect(result).toBe('failed');
        expect(audioPlayer.currentPlayingId).toBeNull();
        expect(env.createdSources[0].disconnect).toHaveBeenCalledTimes(1);
        expect(env.createdSources[0].onended).toBeNull();
    });

    it('starts cached playback synchronously in the same turn without microtask delay', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        await audioPlayer.preload(['https://example.com/cached.mp3']);
        expect(env.createdSources).toHaveLength(0);

        const playPromise = audioPlayer.play(
            'https://example.com/cached.mp3',
            'cached-id',
        );

        // Synchronously started before any await / microtask flush
        expect(env.createdSources).toHaveLength(1);
        expect(env.createdSources[0].start).toHaveBeenCalledWith(0);
        expect(audioPlayer.currentPlayingId).toBe('cached-id');

        env.createdSources[0].onended?.();
        expect(await playPromise).toBe('ended');
    });

    it('caps preload batch at 50 URLs, skips cached items, and bounds concurrency to 4', async () => {
        const env = setupEnvironment('running');
        let activeFetches = 0;
        let maxActiveFetches = 0;
        const resolvers: Array<() => void> = [];

        env.fetchMock.mockImplementation(() => {
            activeFetches += 1;
            maxActiveFetches = Math.max(maxActiveFetches, activeFetches);
            return new Promise((resolve) => {
                resolvers.push(() => {
                    activeFetches -= 1;
                    resolve({
                        ok: true,
                        arrayBuffer: async () => new ArrayBuffer(8),
                    });
                });
            });
        });

        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        const urls = Array.from(
            { length: 65 },
            (_, i) => `https://example.com/batch-${i}.mp3`,
        );
        const preloadPromise = audioPlayer.preload(urls);

        // Drain queued async fetch completions
        while (resolvers.length > 0) {
            const next = resolvers.shift()!;
            next();
            await flushMicrotasks(4);
        }
        await preloadPromise;

        expect(maxActiveFetches).toBeLessThanOrEqual(4);
        expect(env.fetchMock).toHaveBeenCalledTimes(50);
        expect(audioPlayer.cacheSize).toBe(50);

        // Preloading already-cached URLs performs zero fetches
        await audioPlayer.preload(urls.slice(0, 10));
        expect(env.fetchMock).toHaveBeenCalledTimes(50);
    });
});

describe('audioPlayer comprehensive state-machine & LRU property tests', () => {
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

    it('maintains all safety, settlement, node-cleanup, and recovery invariants under faults', async () => {
        const urlPool = Array.from(
            { length: 20 },
            (_, i) => `https://example.com/fault-${i}.mp3`,
        );

        for (let seed = 1; seed <= 30; seed++) {
            vi.resetModules();
            vi.clearAllMocks();
            const env = setupEnvironment('running');
            const rand = createRng(seed * 104729);

            let hangNextFetch = false;
            let throwNextStart = false;

            const baseFetch = env.fetchMock.getMockImplementation()!;
            env.fetchMock.mockImplementation(
                (url?: RequestInfo | URL, init?: RequestInit) => {
                    if (hangNextFetch) {
                        hangNextFetch = false;
                        return new Promise(() => {});
                    }
                    return baseFetch(url, init);
                },
            );

            const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

            interface TrackedPlay {
                promise: Promise<PlayResult>;
                settledCount: number;
                result: PlayResult | null;
                sourceIndex: number;
                staleOnEnded: (() => void) | null;
            }

            const history: TrackedPlay[] = [];
            let activeId: string | null = null;
            let activeSourceIndex: number | null = null;
            let patchedContexts = 0;

            const patchNewContexts = () => {
                while (patchedContexts < env.createdContexts.length) {
                    const ctx = env.createdContexts[patchedContexts++];
                    const origCreate = ctx.createBufferSource;
                    ctx.createBufferSource = vi.fn(() => {
                        const src = origCreate();
                        if (throwNextStart) {
                            throwNextStart = false;
                            src.start.mockImplementationOnce(() => {
                                throw new Error('Simulated start error');
                            });
                        }
                        return src;
                    });
                }
            };

            for (let step = 0; step < 40; step++) {
                const action = Math.floor(rand() * 8);

                if (action <= 2) {
                    // Play (normal or autoPlay, occasionally with hung fetch or start throw)
                    const urlIndex = Math.floor(rand() * urlPool.length);
                    const id = `id-${urlIndex % 10}`;
                    const autoPlay = action === 1;
                    hangNextFetch = action === 2 && rand() < 0.5;
                    throwNextStart = !hangNextFetch && rand() < 0.2;

                    const prevSourcesLen = env.createdSources.length;
                    activeId = null;
                    activeSourceIndex = null;

                    patchNewContexts();
                    const promise = audioPlayer.play(urlPool[urlIndex], id, {
                        autoPlay,
                    });
                    patchNewContexts();

                    const record: TrackedPlay = {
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
                    hangNextFetch = false;
                    throwNextStart = false;

                    if (env.createdSources.length > prevSourcesLen) {
                        const newIdx = env.createdSources.length - 1;
                        const src = env.createdSources[newIdx];
                        const startFailed =
                            src.start.mock.results[0]?.type === 'throw';
                        record.sourceIndex = newIdx;
                        record.staleOnEnded = src.onended;
                        if (!startFailed) {
                            activeId = id;
                            activeSourceIndex = newIdx;
                        }
                    }
                } else if (action === 3) {
                    audioPlayer.stop();
                    activeId = null;
                    activeSourceIndex = null;
                    await flushMicrotasks();
                } else if (action === 4 && history.length > 0) {
                    const target = history[Math.floor(rand() * history.length)];
                    if (target.sourceIndex >= 0) {
                        const source = env.createdSources[target.sourceIndex];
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
                } else if (action === 5 && env.createdContexts.length > 0) {
                    const ctx =
                        env.createdContexts[env.createdContexts.length - 1];
                    ctx.state = rand() < 0.7 ? 'interrupted' : 'closed';
                    ctx.onstatechange?.();
                    activeId = null;
                    activeSourceIndex = null;
                    await flushMicrotasks();
                } else if (action === 6) {
                    env.mockDocument.hidden = !env.mockDocument.hidden;
                    env.documentTarget.dispatch('visibilitychange');
                    await flushMicrotasks();
                } else {
                    const ms = rand() < 0.5 ? 3_000 : 10_000;
                    await vi.advanceTimersByTimeAsync(ms);
                    await flushMicrotasks();
                }

                // Invariant 1: single-playback exclusivity
                expect(audioPlayer.currentPlayingId).toBe(activeId);

                // Invariant 2: LRU bound
                expect(audioPlayer.cacheSize).toBeLessThanOrEqual(50);

                // Invariant 3: active source means latest AudioContext is running
                if (activeId !== null && env.createdContexts.length > 0) {
                    const latestCtx =
                        env.createdContexts[env.createdContexts.length - 1];
                    expect(latestCtx.state).toBe('running');
                }

                // Invariant 4: zero orphan connected AudioNodes
                for (let idx = 0; idx < env.createdSources.length; idx++) {
                    if (idx !== activeSourceIndex) {
                        expect(
                            env.createdSources[idx].disconnect.mock.calls
                                .length,
                        ).toBeGreaterThanOrEqual(1);
                    }
                }
            }

            audioPlayer.stop();
            await flushMicrotasks();
            await vi.advanceTimersByTimeAsync(10_000);
            await flushMicrotasks();

            if (env.createdContexts.length > 0) {
                const latestCtx =
                    env.createdContexts[env.createdContexts.length - 1];
                expect(['suspended', 'interrupted', 'closed']).toContain(
                    latestCtx.state,
                );
            }

            for (const entry of history) {
                expect(entry.settledCount).toBe(1);
                expect(['ended', 'stopped', 'failed']).toContain(entry.result);
            }
        }
    });

    it('matches a reference LRU model across random preload batches, failures, and cache hits', async () => {
        const urlPool = Array.from(
            { length: 70 },
            (_, i) => `https://example.com/lru-${i}.mp3`,
        );

        for (let seed = 1; seed <= 15; seed++) {
            vi.resetModules();
            vi.clearAllMocks();
            const env = setupEnvironment('running');
            const rand = createRng(seed * 31337);

            const failingUrls = new Set<string>();
            for (const url of urlPool) {
                if (rand() < 0.15) {
                    failingUrls.add(url);
                }
            }

            let activeFetches = 0;
            let maxActiveFetches = 0;
            env.fetchMock.mockImplementation(
                async (input?: RequestInfo | URL) => {
                    const url =
                        typeof input === 'string'
                            ? input
                            : input instanceof URL
                              ? input.href
                              : (input?.url ?? '');
                    activeFetches += 1;
                    maxActiveFetches = Math.max(
                        maxActiveFetches,
                        activeFetches,
                    );
                    await Promise.resolve();
                    activeFetches -= 1;
                    if (failingUrls.has(url)) {
                        return {
                            ok: false,
                            arrayBuffer: async () => new ArrayBuffer(0),
                        };
                    }
                    return {
                        ok: true,
                        arrayBuffer: async () => new ArrayBuffer(8),
                    };
                },
            );

            const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

            // Simple array-based LRU reference model (oldest at index 0, newest at end)
            const refLru: string[] = [];
            const refTouch = (url: string) => {
                const idx = refLru.indexOf(url);
                if (idx !== -1) {
                    refLru.splice(idx, 1);
                    refLru.push(url);
                    return true;
                }
                return false;
            };
            const refInsert = (url: string) => {
                const idx = refLru.indexOf(url);
                if (idx !== -1) {
                    refLru.splice(idx, 1);
                } else if (refLru.length >= 50) {
                    refLru.shift();
                }
                refLru.push(url);
            };

            for (let step = 0; step < 20; step++) {
                if (rand() < 0.7) {
                    const batchSize = 1 + Math.floor(rand() * 25);
                    const batch: string[] = [];
                    for (let i = 0; i < batchSize; i++) {
                        batch.push(
                            rand() < 0.1
                                ? ''
                                : urlPool[Math.floor(rand() * urlPool.length)],
                        );
                    }

                    await audioPlayer.preload(batch);

                    const seen = new Set<string>();
                    let queued = 0;
                    for (const url of batch) {
                        if (!url || seen.has(url)) {
                            continue;
                        }
                        seen.add(url);
                        if (refTouch(url)) {
                            continue;
                        }
                        queued += 1;
                        if (!failingUrls.has(url)) {
                            refInsert(url);
                        }
                        if (queued >= 50) {
                            break;
                        }
                    }
                } else {
                    const url = urlPool[Math.floor(rand() * urlPool.length)];
                    const prevCreated = env.createdSources.length;
                    const playPromise = audioPlayer.play(url, 'lru-check');
                    await flushMicrotasks();

                    if (!failingUrls.has(url)) {
                        refInsert(url);
                        if (env.createdSources.length > prevCreated) {
                            env.createdSources[
                                env.createdSources.length - 1
                            ].onended?.();
                        }
                    }
                    await playPromise;
                }

                expect(audioPlayer.cacheSize).toBe(refLru.length);
                expect(audioPlayer.cacheSize).toBeLessThanOrEqual(50);
            }

            expect(maxActiveFetches).toBeLessThanOrEqual(4);

            // Verify exact retained set against reference LRU via fetch count on cached items
            const fetchesBeforeCheck = env.fetchMock.mock.calls.length;
            await audioPlayer.preload(refLru);
            expect(env.fetchMock.mock.calls.length).toBe(fetchesBeforeCheck);
        }
    });
});
