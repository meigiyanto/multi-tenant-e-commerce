<?php

namespace App\\Http\\Controllers\\Teams;

use App\\Enums\\TeamRole;
use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Teams\\CreateTeamInvitationRequest;
use App\\Http\\Requests\\Teams\\RespondToTeamInvitationRequest;
use App\\Models\\Team;
use App\\Models\\TeamInvitation;
use App\\Notifications\\Teams\\TeamInvitation as TeamInvitationNotification;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\Support\\Facades\\Notification;
use Inertia\\Inertia;
use Inertia\\Response;

class TeamInvitationController extends Controller
{
    public function show(TeamInvitation $invitation): Response|RedirectResponse
    {
        if ($invitation->isAccepted() || $invitation->isExpired()) {
            return Inertia::render('teams/invitations/show', [
                'invitation' => ['teamName' => $invitation->team->name, 'email' => $invitation->email],
                'status' => $invitation->isAccepted() ? 'accepted' : 'expired',
                'authenticatedEmail' => Auth::user()?->email,
                'emailMatches' => false,
            ]);
        }

        if (! Auth::check()) {
            return to_route('login', ['invitation' => $invitation->code]);
        }

        return Inertia::render('teams/invitations/show', [
            'invitation' => [
                'code' => $invitation->code,
                'teamName' => $invitation->team->name,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
            ],
            'status' => 'pending',
            'authenticatedEmail' => Auth::user()->email,
            'emailMatches' => strcasecmp(Auth::user()->email, $invitation->email) === 0,
        ]);
    }

    public function switchAccount(TeamInvitation $invitation): RedirectResponse
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return to_route('login', ['invitation' => $invitation->code])
            ->with('status', __('You have been signed out. Log in using the invited email address.'));
    }

    public function store(CreateTeamInvitationRequest $request, Team $team): RedirectResponse
    {
        Gate::authorize('inviteMember', $team);

        $invitation = $team->invitations()->create([
            'email' => $request->validated('email'),
            'role' => TeamRole::from($request->validated('role')),
            'invited_by' => $request->user('web')->id,
            'expires_at' => now()->addDays(3),
        ]);

        Notification::route('mail', $invitation->email)->notify(new TeamInvitationNotification($invitation));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    public function destroy(Team $team, TeamInvitation $invitation): RedirectResponse
    {
        abort_unless($invitation->team_id === $team->id, 404);
        Gate::authorize('cancelInvitation', $team);
        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation cancelled.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    public function accept(RespondToTeamInvitationRequest $request, TeamInvitation $invitation): RedirectResponse
    {
        $user = $request->user('web');

        DB::transaction(function () use ($user, $invitation) {
            $team = $invitation->team;
            $team->memberships()->firstOrCreate(['user_id' => $user->id], ['role' => $invitation->role]);
            $invitation->update(['accepted_at' => now()]);
            $user->switchTeam($team);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation accepted.')]);

        return to_route('dashboard', ['current_team' => $invitation->team->slug]);
    }

    public function decline(RespondToTeamInvitationRequest $request, TeamInvitation $invitation): RedirectResponse
    {
        $invitation->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation declined.')]);

        return to_route('home');
    }
}
