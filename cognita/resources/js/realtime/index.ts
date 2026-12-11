/**
 * Selection of a realtime transport.
 *
 * The server provides the transport name in realtime config. This module maps
 * that name to a client transport. A new provider requires a new transport
 * class and an entry in FACTORIES.
 */
import { LiveKitTransport } from './livekit-transport';
import { LocalTransport } from './local-transport';
import type { CallTransport, RealtimeConfig, TransportFactory, TransportOptions } from './types';

export * from './protocol';
export type * from './types';
export { JOIN_PHASE_LABEL, disconnectReasonMessage, joinError, microphoneError } from './messages';

const FACTORIES: Record<string, TransportFactory> = {
    livekit: (config, options) => new LiveKitTransport(config, options),
    local: (config, options) => new LocalTransport(config, options),
};

/**
 * Creates the transport named by the realtime config.
 *
 * Uses the local transport when no provider is configured.
 *
 * @param config - The realtime configuration from the server.
 * @param options - Options passed to the transport constructor.
 * @returns The transport for the configured driver, or the local transport.
 */
export function createCallTransport(config: RealtimeConfig, options: TransportOptions): CallTransport {
    // Use the local transport when the server has no provider configured.
    // It shares board and presence frames between tabs on this device.
    const driver = config.configured ? config.driver : 'local';
    const factory = FACTORIES[driver] ?? FACTORIES.local;

    return factory(config, options);
}
