import { Form, Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type Props = {
    invitation: {
        code?: string;
        teamName: string;
        email: string;
        role?: string;
    };
    status: 'pending' | 'accepted' | 'expired';
    authenticatedEmail?: string | null;
    emailMatches: boolean;
};

export default function ShowInvitation({ invitation, status, authenticatedEmail, emailMatches }: Props) {
    const base = `/invitations/${invitation.code ?? ''}`;

    return (
        <>
            <Head title="Team invitation" />
            <div className="mx-auto flex min-h-[60vh] w-full max-w-lg items-center px-4 py-10">
                <div className="w-full space-y-6 rounded-xl border bg-card p-6 shadow-sm">
                    <div className="space-y-2">
                        <p className="text-sm font-medium text-muted-foreground">Team invitation</p>
                        <h1 className="text-2xl font-semibold">Join {invitation.teamName}</h1>
                        <p className="text-sm text-muted-foreground">
                            This invitation was sent to <strong>{invitation.email}</strong>
                            {invitation.role ? ` as ${invitation.role}.` : '.'}
                        </p>
                    </div>
                    {status === 'accepted' && <p className="rounded-md bg-muted p-4 text-sm">This invitation has already been accepted.</p>}
                    {status === 'expired' && <p className="rounded-md bg-muted p-4 text-sm">This invitation has expired. Ask the team owner to send a new invitation.</p>}
                    {status === 'pending' && authenticatedEmail && !emailMatches && (
                        <div className="space-y-4">
                            <div className="rounded-md border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                                You are currently signed in as <strong>{authenticatedEmail}</strong>. This invitation belongs to <strong>{invitation.email}</strong>. You must switch accounts before accepting it.
                            </div>
                            <Form action={`${base}/switch-account`} method="post">
                                <Button type="submit" className="w-full">
                                    Sign out and continue with invited account
                                </Button>
                            </Form>
                        </div>
                    )}
                    {status === 'pending' && authenticatedEmail && emailMatches && (
                        <div className="space-y-3">
                            <p className="rounded-md bg-muted p-4 text-sm">You are signed in with the invited email address. You can now accept or decline this invitation.</p>
                            <Form action={`${base}/accept`} method="post">
                                <Button type="submit" className="w-full">
                                    Accept invitation
                                </Button>
                            </Form>
                            <Form action={base} method="delete">
                                <Button type="submit" variant="outline" className="w-full">
                                    Decline invitation
                                </Button>
                            </Form>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

ShowInvitation.layout = {
    title: 'Team invitation',
    description: 'Review and respond to your team invitation',
};
