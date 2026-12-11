import type { BoardStroke } from '@/types';

/**
 * Tracks stroke ownership for undo.
 *
 * The ledger stores the identifiers of strokes drawn by this client and the
 * owner of each known stroke. Callers use it to allow undo only for a stroke
 * drawn by the current user, except for the host.
 */

/**
 * Records which strokes belong to this client and who drew other strokes.
 */
export class StrokeLedger {
    private own: number[] = [];
    private owners = new Map<number, string>();

    /**
     * Creates a StrokeLedger.
     *
     * @param limit - Maximum number of this client's stroke identifiers to keep.
     */
    constructor(private readonly limit = 60) {}

    /**
     * Records a stroke drawn by this client.
     *
     * @param id - The stroke identifier.
     * @param owner - The identity of the stroke owner, or null when unknown.
     */
    remember(id: number, owner: string | null): void {
        this.own.push(id);

        if (this.own.length > this.limit) {
            this.own = this.own.slice(-this.limit);
        }

        if (owner !== null) {
            this.owners.set(id, owner);
        }
    }

    /**
     * Removes a stroke identifier from this client's strokes.
     *
     * @param id - The stroke identifier to remove.
     */
    forget(id: number): void {
        this.own = this.own.filter((value) => value !== id);
    }

    /**
     * Records the owner of a stroke received from another participant.
     *
     * @param id - The stroke identifier.
     * @param owner - The identity of the stroke owner, or null when unknown.
     */
    attribute(id: number, owner: string | null): void {
        if (owner !== null) {
            this.owners.set(id, owner);
        }
    }

    /**
     * Returns the newest stroke drawn by this client that is still present.
     *
     * @param strokes - The strokes currently on the board.
     * @returns The stroke identifier, or null when none of this client's strokes are present.
     */
    latestOn(strokes: BoardStroke[]): number | null {
        const present = new Set(strokes.map((stroke) => stroke.id));

        for (let index = this.own.length - 1; index >= 0; index -= 1) {
            if (present.has(this.own[index])) {
                return this.own[index];
            }
        }

        return null;
    }

    /**
     * Returns whether this client has a stroke on the board.
     *
     * @param strokes - The strokes currently on the board.
     * @returns True when latestOn returns a stroke identifier.
     */
    hasAnythingOn(strokes: BoardStroke[]): boolean {
        return this.latestOn(strokes) !== null;
    }

    /**
     * Returns the recorded owner of a stroke.
     *
     * @param id - The stroke identifier.
     * @returns The owner identity, or null when the owner is not recorded.
     */
    ownerOf(id: number): string | null {
        return this.owners.get(id) ?? null;
    }

    /**
     * Clears all recorded stroke identifiers and owners.
     */
    reset(): void {
        this.own = [];
        this.owners.clear();
    }
}
