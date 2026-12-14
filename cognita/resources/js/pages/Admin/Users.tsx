import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowsLeftRight, EnvelopeSimple, Trash, UserPlus } from '@phosphor-icons/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import ConfirmDialog, { type ConfirmRequest } from '@/components/ui/ConfirmDialog';
import EmptyState from '@/components/ui/EmptyState';
import { Field, TextInput } from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import ModalFooter from '@/components/ui/ModalFooter';
import Pagination from '@/components/ui/Pagination';
import RoleChip from '@/components/ui/RoleChip';
import FilterBar from '@/components/ui/FilterBar';
import SearchInput from '@/components/ui/SearchInput';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { Paginated, SharedProps } from '@/types';

/**
 * A user account shown in the admin users table.
 *
 * @property id - The user ID.
 * @property name - The user's name.
 * @property email - The user's email address.
 * @property role - The user's role.
 * @property created_at - The date the account was created, or null if unavailable.
 * @property invited_at - The date an instructor invitation was last sent, or null.
 */
interface AdminUser {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'instructor' | 'student';
    created_at: string | null;
    invited_at: string | null;
}

/**
 * Props for the admin users page.
 *
 * @property users - The paginated list of user accounts.
 * @property stats - Account totals by role shown above the table.
 * @property filters - The current search text and role filter.
 */
interface UsersProps {
    users: Paginated<AdminUser>;
    stats: { total: number; admins: number; instructors: number; students: number };
    filters: { search: string; role: string };
}

/**
 * The admin users page.
 *
 * This page lists user accounts with totals by role. An administrator can
 * search accounts, filter by role, invite an instructor, resend an
 * invitation, change a role from a dialog, or delete an account. Role
 * changes are confirmed in a dialog rather than applied from an inline
 * dropdown, so a stray click cannot grant access by accident.
 *
 * @param props.users - The paginated list of user accounts.
 * @param props.stats - Account totals by role shown above the table.
 * @param props.filters - The current search text and role filter.
 * @returns The users table page.
 */
export default function AdminUsers({ users, stats, filters }: UsersProps) {
    const page = usePage<SharedProps>();
    const currentUserId = page.props.auth.user?.id ?? null;

    const [search, setSearch] = useState(filters.search);
    const [inviting, setInviting] = useState(false);
    const [roleUser, setRoleUser] = useState<AdminUser | null>(null);
    const [roleValue, setRoleValue] = useState<string>('student');
    const [savingRole, setSavingRole] = useState(false);
    const [resendingId, setResendingId] = useState<number | null>(null);
    const [confirmDelete, setConfirmDelete] = useState<ConfirmRequest | null>(null);
    const invite = useForm({ name: '', email: '' });

    const statCards = [
        { label: 'Total people', value: stats.total },
        { label: 'Admins', value: stats.admins },
        { label: 'Instructors', value: stats.instructors },
        { label: 'Students', value: stats.students },
    ];

    function filter(event: FormEvent): void {
        event.preventDefault();
        router.get(routes.admin.users, { search, role: filters.role }, { preserveState: true, preserveScroll: true });
    }

    function setRole(role: string): void {
        router.get(routes.admin.users, { search: filters.search, role }, { preserveState: true, preserveScroll: true });
    }

    function sendInvite(event: FormEvent): void {
        event.preventDefault();
        invite.post(routes.admin.usersInvite, {
            preserveScroll: true,
            onSuccess: () => {
                setInviting(false);
                invite.reset();
            },
        });
    }

    function openRole(user: AdminUser): void {
        setRoleUser(user);
        setRoleValue(user.role);
    }

    function saveRole(event: FormEvent): void {
        event.preventDefault();

        if (roleUser === null) {
            return;
        }

        setSavingRole(true);
        router.patch(
            routes.admin.userRole(roleUser.id),
            { role: roleValue },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSavingRole(false);
                    setRoleUser(null);
                },
            },
        );
    }

    function resendInvitation(user: AdminUser): void {
        setResendingId(user.id);
        router.post(routes.admin.usersResendInvitation(user.id), {}, {
            preserveScroll: true,
            onFinish: () => setResendingId(null),
        });
    }

    function askDelete(user: AdminUser): void {
        setConfirmDelete({
            title: 'Delete this account?',
            description: `${user.name} (${user.email}) will be removed permanently, including their classes and courses where applicable.`,
            confirmLabel: 'Delete account',
            tone: 'danger',
            onConfirm: () => router.delete(routes.admin.user(user.id), { preserveScroll: true }),
        });
    }

    return (
        <>
            <Head title="People" />

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="page-title">People</h1>
                    <p className="page-sub">
                        Accounts, roles, and invitations in one place. Invite instructors, resend an invitation when
                        one goes missing, or change a role from its dialog.
                    </p>
                </div>

                <Button type="button" variant="primary" onClick={() => setInviting(true)}>
                    <UserPlus size={16} weight="bold" aria-hidden="true" />
                    Invite instructor
                </Button>
            </header>

            <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="People summary">
                {statCards.map((stat) => (
                    <div key={stat.label} className="card p-4">
                        <p className="meta">{stat.label}</p>
                        <p className="mt-1 text-[22px] leading-none font-semibold tracking-[-0.02em] text-ink tabular-nums">
                            {stat.value}
                        </p>
                    </div>
                ))}
            </section>

            <div className="card">
                <div className="card-head">
                    <form onSubmit={filter} className="flex flex-1 flex-wrap items-center gap-2">
                        <SearchInput
                            className="min-w-[220px] flex-1"
                            value={search}
                            onChange={setSearch}
                            placeholder="Search name or email"
                            ariaLabel="Search people"
                        />
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                    </form>

                    <FilterBar active={filters.role !== ''}>
                        <div className="flex items-center gap-1 rounded-full bg-surface-sunken p-1" role="group" aria-label="Filter by role">
                            {[
                                { value: '', label: 'All' },
                                { value: 'admin', label: 'Admins' },
                                { value: 'instructor', label: 'Instructors' },
                                { value: 'student', label: 'Students' },
                            ].map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    onClick={() => setRole(option.value)}
                                    className={cn(
                                        'rounded-full px-3 py-2 text-xs font-medium transition',
                                        filters.role === option.value
                                            ? 'bg-surface text-ink shadow-[0_1px_2px_rgba(25,28,32,0.08)]'
                                            : 'text-ink-muted hover:text-ink',
                                    )}
                                    aria-pressed={filters.role === option.value}
                                >
                                    {option.label}
                                </button>
                            ))}
                        </div>
                    </FilterBar>
                </div>

                {users.data.length === 0 ? (
                    <EmptyState title="No accounts match" body="Try a different search term or clear the role filter." />
                ) : (
                    <div className="table-wrap">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Person</th>
                                    <th className="th">Role</th>
                                    <th className="th">Joined</th>
                                    <th className="th text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.data.map((user) => (
                                    <tr key={user.id} className="row-hover">
                                        <td className="td">
                                            <div className="flex items-center gap-3">
                                                <Avatar name={user.name} size="sm" />
                                                <div className="min-w-0">
                                                    <p className="flex flex-wrap items-center gap-2 font-medium text-ink">
                                                        <span className="truncate">{user.name}</span>
                                                        {user.invited_at !== null ? (
                                                            <span className="chip chip-brand">Invited</span>
                                                        ) : null}
                                                    </p>
                                                    <p className="truncate text-xs text-ink-muted">{user.email}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="td">
                                            <RoleChip role={user.role} />
                                        </td>
                                        <td className="td tabular">{user.created_at ?? '—'}</td>
                                        <td className="td">
                                            <div className="flex flex-wrap items-center justify-end gap-1">
                                                {user.invited_at !== null ? (
                                                    <Button
                                                        variant="quiet"
                                                        size="sm"
                                                        disabled={resendingId === user.id}
                                                        onClick={() => resendInvitation(user)}
                                                    >
                                                        <EnvelopeSimple size={14} aria-hidden="true" />
                                                        {resendingId === user.id ? 'Sending' : 'Resend'}
                                                    </Button>
                                                ) : null}

                                                {user.id !== currentUserId ? (
                                                    <>
                                                        <Button variant="quiet" size="sm" onClick={() => openRole(user)}>
                                                            <ArrowsLeftRight size={14} aria-hidden="true" />
                                                            Role
                                                        </Button>
                                                        <Button
                                                            variant="quiet"
                                                            size="sm"
                                                            className="text-danger hover:bg-danger-soft"
                                                            onClick={() => askDelete(user)}
                                                        >
                                                            <Trash size={14} aria-hidden="true" />
                                                            Delete
                                                        </Button>
                                                    </>
                                                ) : (
                                                    <span className="px-2 text-xs text-ink-muted">You</span>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination paginator={users} />
            </div>

            <Modal
                open={inviting}
                title="Invite an instructor"
                description="Creates the account and emails a secure link to set a password. The invite expires in 60 minutes."
                onClose={() => setInviting(false)}
            >
                <form onSubmit={sendInvite} className="flex flex-col gap-4">
                    <Field label="Full name" error={invite.errors.name}>
                        {(id) => (
                            <TextInput
                                id={id}
                                value={invite.data.name}
                                onChange={(event) => invite.setData('name', event.target.value)}
                                placeholder="Dr. Amara Okafor"
                                invalid={Boolean(invite.errors.name)}
                                disabled={invite.processing}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Field label="Email address" error={invite.errors.email}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="email"
                                value={invite.data.email}
                                onChange={(event) => invite.setData('email', event.target.value)}
                                placeholder="amara@school.edu"
                                invalid={Boolean(invite.errors.email)}
                                disabled={invite.processing}
                            />
                        )}
                    </Field>

                    <ModalFooter
                        onCancel={() => setInviting(false)}
                        submitLabel="Send invitation"
                        busyLabel="Sending"
                        busy={invite.processing}
                        icon={<EnvelopeSimple size={15} weight="bold" aria-hidden="true" />}
                    />
                </form>
            </Modal>

            <Modal
                open={roleUser !== null}
                title="Change role"
                description={
                    roleUser === null
                        ? undefined
                        : `${roleUser.name} · ${roleUser.email}. The new role decides which dashboard this account can open.`
                }
                onClose={() => setRoleUser(null)}
            >
                <form onSubmit={saveRole} className="flex flex-col gap-4">
                    <Field label="New role">
                        {(id) => (
                            <Select
                                id={id}
                                value={roleValue}
                                onChange={setRoleValue}
                                options={[
                                    { value: 'student', label: 'Student' },
                                    { value: 'instructor', label: 'Instructor' },
                                    { value: 'admin', label: 'Admin' },
                                ]}
                            />
                        )}
                    </Field>

                    <ModalFooter
                        onCancel={() => setRoleUser(null)}
                        submitLabel="Save role"
                        busyLabel="Saving"
                        busy={savingRole}
                    />
                </form>
            </Modal>

            <ConfirmDialog request={confirmDelete} onClose={() => setConfirmDelete(null)} />
        </>
    );
}
