import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

interface MockBufferSource {
    buffer: AudioBuffer | null;
    onended: (() => void) | null;
    connect: ReturnType<typeof vi.fn>;
    start: ReturnType<typeof vi.fn>;
    stop: ReturnType<typeof vi.fn>;
    disconnect: ReturnType<typeof vi.fn>;
}

interface MockAudioContextInstance {
    state: AudioContextState;
    currentTime: number;
    destination: AudioDestinationNode;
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
        state: AudioContextState = initialState;
        currentTime = 0;
        destination = {} as AudioDestinationNode;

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

        await audioPlayer.play('https://example.com/word-1.mp3', 'word-1');
        expect(env.createdContexts).toHaveLength(1);
        const context = env.createdContexts[0];
        const firstSource = env.createdSources[0];

        firstSource.onended?.();
        expect(firstSource.disconnect).toHaveBeenCalledTimes(1);
        expect(context.suspend).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(4_999);
        expect(context.suspend).not.toHaveBeenCalled();

        await audioPlayer.play('https://example.com/word-2.mp3', 'word-2');
        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).not.toHaveBeenCalled();

        const secondSource = env.createdSources[1];
        secondSource.onended?.();

        await vi.advanceTimersByTimeAsync(5_000);
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');
    });

    it('suspends immediately on visibilitychange when idle and defers until onended if playing', async () => {
        const env = setupEnvironment('running');
        const { audioPlayer } = await import('@/lib/audioPlayer.svelte');

        await audioPlayer.play('https://example.com/word-1.mp3', 'word-1');
        const context = env.createdContexts[0];
        const source = env.createdSources[0];

        env.mockDocument.hidden = true;
        env.documentTarget.dispatch('visibilitychange');
        expect(context.suspend).not.toHaveBeenCalled();

        source.onended?.();
        await Promise.resolve();
        expect(context.suspend).toHaveBeenCalledTimes(1);
        expect(context.state).toBe('suspended');

        // Re-start while visible, finish, then hide while idle
        env.mockDocument.hidden = false;
        await audioPlayer.play('https://example.com/word-1.mp3', 'word-1');
        env.createdSources[1].onended?.();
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

        await audioPlayer.play('https://example.com/word-1.mp3', 'word-1');
        const firstSource = env.createdSources[0];
        const staleOnEnded = firstSource.onended;
        expect(audioPlayer.currentPlayingId).toBe('word-1');

        await audioPlayer.play('https://example.com/word-1.mp3', 'word-1');
        const secondSource = env.createdSources[1];
        expect(firstSource.onended).toBeNull();
        expect(audioPlayer.currentPlayingId).toBe('word-1');

        staleOnEnded?.();
        expect(audioPlayer.currentPlayingId).toBe('word-1');
        expect(audioPlayer.isPlaying('word-1')).toBe(true);

        secondSource.onended?.();
        expect(audioPlayer.currentPlayingId).toBeNull();
    });
});
