<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\JoinClassroomRequest;
use App\Models\User;
use App\Services\ClassroomAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Handles joining a classroom with a class key. Guests are sent to sign-in
 * with the key stored in the session. Signed-in students join the
 * classroom and are redirected to the class call.
 */
class JoinController extends Controller
{
    public function __construct(private readonly ClassroomAccess $access) {}

    /**
     * Joins a classroom with a submitted join key, or stores the key for a
     * guest who must sign in first.
     *
     * For a guest the key is written to the session and the user is redirected
     * to sign-in with a success flash message. For a signed-in student a
     * classroom membership is created in the database and the user is
     * redirected to the class call with a success flash message. Non-student
     * users are redirected to their home page with an error flash message.
     *
     * @param  JoinClassroomRequest  $request  Validated join key.
     */
    public function store(JoinClassroomRequest $request): RedirectResponse
    {
        /** @var array{key: string} $data */
        $data = $request->validated();

        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            $classroom = $this->access->lookupByJoinCode($data['key']);

            if ($classroom === null) {
                throw ValidationException::withMessages([
                    'key' => 'That class key does not match any class. Please check the key with your instructor.',
                ]);
            }

            $request->session()->put('pending_join_key', $classroom->join_code);

            return redirect()
                ->route('login')
                ->with('success', 'Please sign in. We will then take you to '.$classroom->name.'.');
        }

        if (! $user->isStudent()) {
            return redirect($this->access->dashboardFor($user))
                ->with('error', 'You need a student account to join a class with a key.');
        }

        $classroom = $this->access->join($user, $data['key']);

        return redirect()
            ->route('call.show', ['classroom' => $classroom->getKey()])
            ->with('success', 'You have joined '.$classroom->name.'.');
    }
}
