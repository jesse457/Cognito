<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Defines the operations required from a realtime call provider.
 *
 * The application accesses the call server only through this contract. Controllers, Inertia props and browser components do not name a specific provider. The page receives a driver name and a token, and the browser selects the matching client adapter.
 *
 * To use another provider, implement this interface in a class under app/Services and configure the class under services.realtime.drivers in config/services.php.
 */
interface RealtimeProvider
{
    /** Returns the short driver name that the browser uses to choose its client adapter. */
    public function driver(): string;

    /** Returns whether this provider has the credentials it needs to create a token. */
    public function configured(): bool;

    /** Throws an exception or aborts the request if this provider is not configured. */
    public function assertConfigured(): void;

    /** Returns the address that a browser must use to reach the call server for the given request. If no request is given, the configured address is used. */
    public function signalUrl(?Request $request = null): string;

    /** Returns a secure address to offer a visitor whose page was loaded over plain HTTP and therefore cannot use the microphone. Returns null if no secure address is available. */
    public function secureUrl(Request $request, ?string $path = null): ?string;

    /** Returns the room name for the given classroom. */
    public function room(Classroom $classroom): string;

    /**
     * Returns a short-lived access grant for one participant in one classroom call. The grant includes the server address, the signed token and the room identity.
     *
     * @return array{url: string, token: string, room: string, identity: string, role: string, expires_at: string}
     */
    public function grant(
        User $user,
        Classroom $classroom,
        string $role,
        ?string $session = null,
        ?Request $request = null,
    ): array;

    /** Removes one participant session from a room through the provider server API. */
    public function removeParticipant(Classroom $classroom, string $identity, ?Request $request = null): void;

    /** Closes the provider room for the classroom, disconnecting all participants. */
    public function endRoom(Classroom $classroom, ?Request $request = null): void;

    /**
     * Allows or denies microphone publishing for one participant in the current call. The permission is kept by the provider for this call only and is not stored by the application. When the participant joins again, the role default applies.
     */
    public function setMicrophonePermission(
        Classroom $classroom,
        string $identity,
        bool $allowed,
        ?Request $request = null,
    ): void;

    /**
     * Returns a health report for the provider. The report checks configuration, the signal address, credentials and media connectivity, in that order.
     *
     * @return array{url: string, secure_url: string|null, checks: list<array{key: string, label: string, ok: bool, detail: string}>}
     */
    public function diagnose(?Request $request = null, ?string $pagePath = null): array;
}
