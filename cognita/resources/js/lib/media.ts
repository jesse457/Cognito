/**
 * Access to the WebRTC peer connections created by the call page.
 *
 * The call page records each peer connection that is created while it is
 * mounted. The recorded connections provide the selected network path and
 * audio packet counts for diagnostics.
 */

/**
 * Peer connections recorded by watchPeerConnections.
 *
 * @property connections - The recorded peer connections.
 */
interface Recorder {
    connections: RTCPeerConnection[];
}

const RECORDER = '__cognitaConnections';

function recorder(): Recorder | null {
    const scope = window as unknown as Record<string, Recorder | undefined>;

    return scope[RECORDER] ?? null;
}

/**
 * Starts recording newly created peer connections.
 *
 * @returns A function that restores the original RTCPeerConnection constructor
 *   and stops recording. This function does nothing when recording is already
 *   unavailable or has already started.
 */
export function watchPeerConnections(): () => void {
    if (typeof window === 'undefined' || typeof window.RTCPeerConnection !== 'function') {
        return () => {};
    }

    if (recorder() !== null) {
        return () => {};
    }

    const scope = window as unknown as Record<string, unknown>;
    const Original = window.RTCPeerConnection;

    scope[RECORDER] = { connections: [] };

    const Wrapped = function (this: unknown, ...args: unknown[]) {
        const connection = new (Original as unknown as new (...rest: unknown[]) => RTCPeerConnection)(...args);
        recorder()?.connections.push(connection);

        return connection;
    } as unknown as typeof RTCPeerConnection;

    Wrapped.prototype = Original.prototype;
    Object.setPrototypeOf(Wrapped, Original);
    window.RTCPeerConnection = Wrapped;

    return () => {
        window.RTCPeerConnection = Original;
        delete scope[RECORDER];
    };
}

/**
 * The selected media path for a peer connection.
 *
 * @property protocol - The transport protocol, such as udp or tcp. Null when
 *   ICE negotiation has not selected a candidate pair.
 * @property route - direct when the server was reached directly, relay when
 *   a TURN relay was used, or unknown when the route is not known.
 * @property remote - The remote candidate address and port, or null when unknown.
 * @property local - The local candidate address and port, or null when unknown.
 * @property packetsIn - The number of inbound audio packets reported.
 * @property packetsOut - The number of outbound audio packets reported.
 * @property connected - Whether the connection state is connected.
 */
export interface MediaPath {
    protocol: string | null;
    route: 'direct' | 'relay' | 'unknown';
    remote: string | null;
    local: string | null;
    packetsIn: number;
    packetsOut: number;
    connected: boolean;
}

/**
 * Returns the media path for the connection with the most inbound audio packets.
 *
 * @returns The media path, or null when no recorded connection is available.
 */
export async function describeMediaPath(): Promise<MediaPath | null> {
    const connections = recorder()?.connections ?? [];

    if (connections.length === 0) {
        return null;
    }

    const paths: MediaPath[] = [];

    for (const connection of connections) {
        if (connection.connectionState === 'closed') {
            continue;
        }

        const path: MediaPath = {
            protocol: null,
            route: 'unknown',
            remote: null,
            local: null,
            packetsIn: 0,
            packetsOut: 0,
            connected: connection.connectionState === 'connected',
        };

        let pairId: string | null = null;

        try {
            const report = await connection.getStats();

            report.forEach((row: Record<string, unknown>) => {
                const type = row.type;

                if (type === 'candidate-pair' && (row.selected === true || row.nominated === true) && row.state === 'succeeded') {
                    pairId = String(row.id);
                }

                if (type === 'inbound-rtp' && row.kind === 'audio') {
                    path.packetsIn += Number(row.packetsReceived ?? 0);
                }

                if (type === 'outbound-rtp' && row.kind === 'audio') {
                    path.packetsOut += Number(row.packetsSent ?? 0);
                }
            });

            if (pairId !== null) {
                const pair = report.get(pairId) as Record<string, unknown> | undefined;

                for (const id of [pair?.localCandidateId, pair?.remoteCandidateId]) {
                    const candidate = typeof id === 'string' ? (report.get(id) as Record<string, unknown> | undefined) : undefined;

                    if (candidate === undefined) {
                        continue;
                    }

                    const where = String(candidate.address ?? '') + ':' + String(candidate.port ?? '');
                    const type = String(candidate.candidateType ?? '');

                    if (candidate.id === pair?.localCandidateId) {
                        path.local = where;
                    } else {
                        path.remote = where;
                        path.protocol = String(candidate.protocol ?? '') || null;
                        path.route = type === 'relay' ? 'relay' : 'direct';
                    }
                }
            }
        } catch {
            continue;
        }

        paths.push(path);
    }

    if (paths.length === 0) {
        return null;
    }

    // Return the connection with the most inbound audio packets.
    return paths.sort((a, b) => b.packetsIn - a.packetsIn)[0];
}

/**
 * Formats a media path as a short diagnostic label.
 *
 * @param path - The media path to format, or null.
 * @returns A label such as "UDP direct 192.168.1.20:7882", or null when the
 *   remote address is not known.
 */
export function describeMediaPathText(path: MediaPath | null): string | null {
    if (path === null || path.remote === null) {
        return null;
    }

    const protocol = (path.protocol ?? 'udp').toUpperCase();
    const route = path.route === 'relay' ? 'via TURN relay' : 'direct';

    return protocol + ' ' + route + ' ' + path.remote;
}
