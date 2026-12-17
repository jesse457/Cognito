import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Books,
    CalendarBlank,
    Camera,
    CaretRight,
    ChalkboardTeacher,
    ClipboardText,
    EnvelopeSimple,
    Key,
    SignOut,
    Trash,
    Users,
} from '@phosphor-icons/react';
import { useRef, useState } from 'react';
import type { ChangeEvent, FormEvent } from 'react';
import SectionCard from '@/components/dashboard/SectionCard';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import ConfirmDialog, { type ConfirmRequest } from '@/components/ui/ConfirmDialog';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import ModalFooter from '@/components/ui/ModalFooter';
import RoleChip from '@/components/ui/RoleChip';
import { signOut } from '@/lib/alerts';
import { routes } from '@/lib/routes';

/**
 * The signed-in user's profile details.
 *
 * @property id - The user ID.
 * @property name - The user's name.
 * @property email - The user's email address.
 * @property bio - The user's short introduction, or null when not set.
 * @property role - The account role.
 * @property role_label - The account role shown to the user.
 * @property status - The account status value.
 * @property status_label - The account status shown to the user.
 * @property initials - Two-letter monogram used when no photo is set.
 * @property avatar_url - URL of the profile photo, or null when none is set.
 * @property email_verified - Whether the email address has been verified.
 * @property member_since - The month and year the account was created.
 */
interface ProfileUser {
    id: number;
    name: string;
    email: string;
    bio: string | null;
    role: 'admin' | 'instructor' | 'student';
    role_label: string;
    status: string;
    status_label: string;
    initials: string;
    avatar_url: string | null;
    email_verified: boolean;
    member_since: string | null;
}

/**
 * Counts shown on the profile page.
 *
 * @property courses_teaching - Courses the user instructs.
 * @property courses_studying - Courses the user is enrolled in.
 * @property classes - Classes the user owns or has joined.
 * @property students - Distinct students in the user's classes, for instructors.
 * @property assignments - Assignments still to hand in, for students.
 * @property people - Total accounts on the platform, for admins.
 * @property courses - Total courses on the platform, for admins.
 */
interface ProfileTotals {
    courses_teaching: number;
    courses_studying: number;
    classes: number;
    students: number;
    assignments: number;
    people: number;
    courses: number;
}

/**
 * Props for the profile page.
 *
 * @property user - The signed-in user's account details.
 * @property totals - Role-aware counts shown in the side panel.
 */
interface ProfileProps {
    user: ProfileUser;
    totals: ProfileTotals;
}

/**
 * The profile page for the signed-in user.
 *
 * This page lets the user update their name, email address, and bio, upload
 * or remove a profile photo, and change their password. A side panel shows
 * role-aware totals and account details.
 *
 * @param props.user - The signed-in user's account details.
 * @param props.totals - Role-aware counts shown in the side panel.
 * @returns The profile page.
 */
export default function Profile({ user, totals }: ProfileProps) {
    const fileInput = useRef<HTMLInputElement | null>(null);
    const [uploading, setUploading] = useState(false);
    const [avatarError, setAvatarError] = useState<string | null>(null);
    const [confirmRemove, setConfirmRemove] = useState<ConfirmRequest | null>(null);
    const [passwordOpen, setPasswordOpen] = useState(false);

    const profileForm = useForm({
        name: user.name,
        email: user.email,
        bio: user.bio ?? '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const stats = user.role === 'admin'
        ? [
            { label: 'People', value: totals.people, href: routes.admin.users, icon: Users },
            { label: 'Courses', value: totals.courses, href: routes.admin.courses, icon: Books },
            { label: 'Classes', value: totals.classes, href: routes.admin.classrooms, icon: ChalkboardTeacher },
        ]
        : user.role === 'instructor'
            ? [
                { label: 'Courses teaching', value: totals.courses_teaching, href: routes.instructor.courses, icon: Books },
                { label: 'Classes', value: totals.classes, href: routes.instructor.classrooms, icon: ChalkboardTeacher },
                { label: 'Students', value: totals.students, href: routes.instructor.students, icon: Users },
            ]
            : [
                { label: 'Courses studying', value: totals.courses_studying, href: routes.student.courses, icon: Books },
                { label: 'Classes', value: totals.classes, href: routes.student.classrooms, icon: ChalkboardTeacher },
                { label: 'Assignments due', value: totals.assignments, href: routes.student.assignments, icon: ClipboardText },
            ];

    const glanceSubtitle = user.role === 'admin'
        ? 'Platform totals at a glance.'
        : user.role === 'instructor'
            ? 'Your teaching at a glance.'
            : 'Your learning at a glance.';

    /**
     * Saves the personal information form.
     *
     * @param event - The form submit event.
     */
    function saveProfile(event: FormEvent): void {
        event.preventDefault();
        profileForm.patch(routes.profileUpdate, { preserveScroll: true });
    }

    /**
     * Uploads the selected photo as soon as it is chosen.
     *
     * @param event - The file input change event.
     */
    function uploadAvatar(event: ChangeEvent<HTMLInputElement>): void {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (file === undefined) {
            return;
        }

        const body = new FormData();
        body.append('avatar', file);

        setUploading(true);
        setAvatarError(null);
        router.post(routes.profileAvatar, body, {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => {
                setAvatarError(errors.avatar ?? 'The photo could not be uploaded. Choose a JPG, PNG, or WebP image under 2 MB.');
            },
            onFinish: () => setUploading(false),
        });
    }

    /** Asks for confirmation before removing the current photo. */
    function askRemoveAvatar(): void {
        setConfirmRemove({
            title: 'Remove your profile photo?',
            description: 'Your initials will be shown instead. You can upload a new photo at any time.',
            confirmLabel: 'Remove photo',
            tone: 'danger',
            onConfirm: () => router.delete(routes.profileAvatar, { preserveScroll: true }),
        });
    }

    /** Opens the password dialog with a clean slate of errors. */
    function openPassword(): void {
        passwordForm.clearErrors();
        setPasswordOpen(true);
    }

    /** Closes the password dialog unless a save is in progress. */
    function closePassword(): void {
        if (passwordForm.processing) {
            return;
        }

        setPasswordOpen(false);
    }

    /**
     * Saves the new password and closes the dialog on success.
     *
     * @param event - The form submit event.
     */
    function savePassword(event: FormEvent): void {
        event.preventDefault();
        passwordForm.put(routes.profilePassword, {
            preserveScroll: true,
            onSuccess: () => {
                setPasswordOpen(false);
                passwordForm.reset();
            },
        });
    }

    return (
        <>
            <Head title="Your profile" />

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="page-title">Your profile</h1>
                    <p className="page-sub">
                        Manage the details people see across Cognita, your profile photo, and the password you use to
                        sign in.
                    </p>
                </div>
            </header>

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div className="flex flex-col gap-6">
                    <section className="card overflow-hidden" aria-label="Your account">
                        <div className="flex flex-col gap-5 p-5 sm:flex-row sm:items-start sm:p-6">
                            <div className="relative shrink-0">
                                <Avatar
                                    name={user.name}
                                    src={user.avatar_url}
                                    size="xl"
                                    className="ring-4 ring-brand-soft"
                                />
                            </div>

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="text-[22px] leading-tight font-semibold tracking-[-0.02em] text-ink">
                                        {user.name}
                                    </p>
                                    <RoleChip role={user.role} />
                                    <span
                                        className={
                                            user.status === 'active'
                                                ? 'chip chip-brand'
                                                : 'chip chip-danger'
                                        }
                                    >
                                        {user.status_label}
                                    </span>
                                </div>

                                <div className="meta mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="inline-flex min-w-0 items-center gap-1.5">
                                        <EnvelopeSimple size={13} aria-hidden="true" />
                                        <span className="truncate">{user.email}</span>
                                    </span>
                                    {user.member_since ? (
                                        <span className="inline-flex items-center gap-1.5">
                                            <CalendarBlank size={13} aria-hidden="true" />
                                            Member since {user.member_since}
                                        </span>
                                    ) : null}
                                </div>

                                {user.bio ? (
                                    <p className="mt-3 max-w-[62ch] text-[13px] leading-relaxed text-ink-muted">
                                        {user.bio}
                                    </p>
                                ) : null}

                                <div className="mt-4 flex flex-wrap items-center gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        loading={uploading}
                                        onClick={() => fileInput.current?.click()}
                                    >
                                        <Camera size={14} aria-hidden="true" />
                                        {user.avatar_url ? 'Change photo' : 'Upload photo'}
                                    </Button>
                                    {user.avatar_url ? (
                                        <Button variant="quiet" size="sm" onClick={askRemoveAvatar}>
                                            <Trash size={14} aria-hidden="true" />
                                            Remove
                                        </Button>
                                    ) : null}
                                </div>

                                <input
                                    ref={fileInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    tabIndex={-1}
                                    aria-hidden="true"
                                    onChange={uploadAvatar}
                                />

                                {avatarError ? (
                                    <p className="error" role="alert">
                                        {avatarError}
                                    </p>
                                ) : (
                                    <p className="hint mt-2">
                                        JPG, PNG, or WebP up to 2 MB. Your photo appears beside your name across the app.
                                    </p>
                                )}
                            </div>
                        </div>
                    </section>

                    <SectionCard
                        title="Personal information"
                        subtitle="This is what instructors and classmates see."
                        bodyClassName="border-t border-line px-5 py-5"
                    >
                        <form onSubmit={saveProfile} className="flex flex-col gap-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="Full name" error={profileForm.errors.name}>
                                    {(id) => (
                                        <TextInput
                                            id={id}
                                            value={profileForm.data.name}
                                            onChange={(event) => profileForm.setData('name', event.target.value)}
                                            autoComplete="name"
                                            required
                                            invalid={Boolean(profileForm.errors.name)}
                                        />
                                    )}
                                </Field>

                                <Field
                                    label="Email address"
                                    error={profileForm.errors.email}
                                    hint="Used to sign in and receive class updates."
                                >
                                    {(id) => (
                                        <TextInput
                                            id={id}
                                            type="email"
                                            value={profileForm.data.email}
                                            onChange={(event) => profileForm.setData('email', event.target.value)}
                                            autoComplete="email"
                                            required
                                            invalid={Boolean(profileForm.errors.email)}
                                        />
                                    )}
                                </Field>
                            </div>

                            <Field
                                label="About you"
                                error={profileForm.errors.bio}
                                hint={`${profileForm.data.bio.length}/500 characters`}
                            >
                                {(id) => (
                                    <TextArea
                                        id={id}
                                        value={profileForm.data.bio}
                                        onChange={(event) => profileForm.setData('bio', event.target.value)}
                                        maxLength={500}
                                        rows={4}
                                        placeholder="A short introduction, your subjects, or how you like to learn."
                                        invalid={Boolean(profileForm.errors.bio)}
                                    />
                                )}
                            </Field>

                            <div className="flex justify-end">
                                <Button type="submit" variant="primary" loading={profileForm.processing}>
                                    Save changes
                                </Button>
                            </div>
                        </form>
                    </SectionCard>

                    <SectionCard
                        title="Password"
                        subtitle="Use a unique password you do not reuse elsewhere."
                        bodyClassName="border-t border-line px-5 py-5"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-soft">
                                    <Key size={16} aria-hidden="true" />
                                </span>
                                <div>
                                    <p className="text-[13px] font-medium text-ink">Sign-in password</p>
                                    <p className="meta">Changing it keeps this account and your classes secure.</p>
                                </div>
                            </div>

                            <Button variant="outline" size="sm" onClick={openPassword}>
                                Change password
                            </Button>
                        </div>
                    </SectionCard>
                </div>

                <div className="flex flex-col gap-6">
                    <SectionCard title="At a glance" subtitle={glanceSubtitle}>
                        <ul className="divide-y divide-line border-t border-line">
                            {stats.map(({ label, value, href, icon: Icon }) => (
                                <li key={label}>
                                    <Link
                                        href={href}
                                        className="group flex items-center justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-surface-sunken/60"
                                    >
                                        <span className="flex min-w-0 items-center gap-2.5 text-[13px] text-ink-muted">
                                            <Icon size={15} className="shrink-0 text-ink-soft" aria-hidden="true" />
                                            <span className="truncate">{label}</span>
                                        </span>
                                        <span className="flex items-center gap-1">
                                            <span className="text-[15px] font-semibold text-ink tabular-nums">
                                                {value}
                                            </span>
                                            <CaretRight
                                                size={13}
                                                className="text-ink-soft transition-transform group-hover:translate-x-0.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>

                    <section className="card overflow-hidden" aria-label="Account details">
                        <div className="border-b border-line px-5 py-4">
                            <h2 className="section-title">Account</h2>
                            <p className="meta mt-0.5">Your role and sign-in status.</p>
                        </div>

                        <dl className="divide-y divide-line text-[13px]">
                            <div className="flex items-center justify-between gap-3 px-5 py-3">
                                <dt className="text-ink-muted">Role</dt>
                                <dd>
                                    <RoleChip role={user.role} />
                                </dd>
                            </div>

                            <div className="flex items-center justify-between gap-3 px-5 py-3">
                                <dt className="text-ink-muted">Status</dt>
                                <dd>
                                    <span
                                        className={
                                            user.status === 'active'
                                                ? 'chip chip-brand'
                                                : 'chip chip-danger'
                                        }
                                    >
                                        {user.status_label}
                                    </span>
                                </dd>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                <dt className="text-ink-muted">Email</dt>
                                <dd className="flex min-w-0 flex-wrap items-center justify-end gap-1.5">
                                    <span className="max-w-[24ch] truncate text-ink">{user.email}</span>
                                    <span
                                        className={
                                            user.email_verified
                                                ? 'chip chip-brand'
                                                : 'chip chip-warn'
                                        }
                                    >
                                        {user.email_verified ? 'Verified' : 'Unverified'}
                                    </span>
                                </dd>
                            </div>

                            {user.member_since ? (
                                <div className="flex items-center justify-between gap-3 px-5 py-3">
                                    <dt className="text-ink-muted">Member since</dt>
                                    <dd className="text-ink">{user.member_since}</dd>
                                </div>
                            ) : null}
                        </dl>

                        <div className="border-t border-line p-2">
                            <button
                                type="button"
                                className="btn btn-quiet btn-sm w-full justify-start text-danger hover:bg-danger-soft"
                                onClick={() => void signOut()}
                            >
                                <SignOut size={14} aria-hidden="true" />
                                Sign out
                            </button>
                        </div>
                    </section>
                </div>
            </div>

            <Modal
                open={passwordOpen}
                title="Change your password"
                description="Enter your current password, then choose a new one."
                onClose={closePassword}
            >
                <form onSubmit={savePassword} className="flex flex-col gap-4">
                    <Field label="Current password" error={passwordForm.errors.current_password}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                value={passwordForm.data.current_password}
                                onChange={(event) => passwordForm.setData('current_password', event.target.value)}
                                autoComplete="current-password"
                                required
                                invalid={Boolean(passwordForm.errors.current_password)}
                            />
                        )}
                    </Field>

                    <Field
                        label="New password"
                        error={passwordForm.errors.password}
                        hint="At least 8 characters."
                    >
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                value={passwordForm.data.password}
                                onChange={(event) => passwordForm.setData('password', event.target.value)}
                                autoComplete="new-password"
                                minLength={8}
                                required
                                invalid={Boolean(passwordForm.errors.password)}
                            />
                        )}
                    </Field>

                    <Field label="Confirm new password" error={passwordForm.errors.password_confirmation}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                value={passwordForm.data.password_confirmation}
                                onChange={(event) => passwordForm.setData('password_confirmation', event.target.value)}
                                autoComplete="new-password"
                                required
                                invalid={Boolean(passwordForm.errors.password_confirmation)}
                            />
                        )}
                    </Field>

                    <ModalFooter
                        onCancel={closePassword}
                        submitLabel="Change password"
                        busyLabel="Saving"
                        busy={passwordForm.processing}
                    />
                </form>
            </Modal>

            <ConfirmDialog request={confirmRemove} onClose={() => setConfirmRemove(null)} />
        </>
    );
}
