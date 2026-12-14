import { ArrowLeft, ArrowRight, HandPalm, LockSimple, ShieldCheck, Sparkle, Spinner, Users } from '@phosphor-icons/react';
import { Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DoctorReportView from '@/components/call/DoctorReportView';
import WaitingRoom from '@/components/call/WaitingRoom';
import { JOIN_PHASE_LABEL, type CallRole, type DoctorReport, type JoinPhase } from '@/realtime';
import type { PaymentState, SessionState } from '@/types';
import { routes } from '@/lib/routes';
import { cn, formatMoment } from '@/lib/utils';

interface CallLobbyProps {
    classroom: { id: number; name: string; join_code: string; course: string | null; instructor: string | null };
    role: CallRole;
    driver: string;
    previewOnly: boolean;
    secureContext: boolean;
    secureUrl: string | null;
    joining: boolean;
    phase: JoinPhase | null;
    error: string | null;
    notice: string | null;
    doctor: DoctorReport | null;
    doctorBusy: boolean;
    sessionState: SessionState;
    sessionTitle: string | null;
    sessionDescription: string | null;
    sessionStartsAt: string | null;
    payment: PaymentState;
    schoolId: string | null;
    schoolIdRequired: boolean;
    schoolIdLabel: string;
    onJoin: () => void;
    onRunDoctor: () => void;
    touchUrl: string;
    backUrl: string;
}

/**
 * The screen shown before a participant joins a call.
 *
 * For students, this screen enforces the session rules. A student cannot
 * enter a session that the instructor has not announced. A session that has
 * ended cannot be rejoined. A session that has been announced but has not
 * opened yet shows the waiting room instead of the call. Drawings made on
 * the board belong to the current room and are not saved for the class.
 *
 * @param props - Classroom details, session state, payment state, and callbacks.
 * @param props.classroom - The class name, join code, course, and instructor shown in the lobby.
 * @param props.role - Whether the current user joins as the host or as a participant.
 * @param props.driver - The name of the configured call driver.
 * @param props.previewOnly - Whether no call server is configured and the board runs in local preview.
 * @param props.secureContext - Whether the page is served from a secure origin.
 * @param props.secureUrl - The secure URL to open when the page is not on a secure origin, or null.
 * @param props.joining - Whether a join attempt is in progress.
 * @param props.phase - The current join phase, or null when not joining.
 * @param props.error - The join error message to show, or null.
 * @param props.notice - The notice message to show when there is no error, or null.
 * @param props.doctor - The result of the last connection check, or null.
 * @param props.doctorBusy - Whether a connection check is running.
 * @param props.sessionState - The state of the session for this class.
 * @param props.sessionTitle - The title of the session, or null to use the class name.
 * @param props.sessionDescription - The description of the session written by the instructor, or null.
 * @param props.sessionStartsAt - The scheduled start time of the session, or null.
 * @param props.payment - The student's payment state for this class.
 * @param props.onJoin - Called when the participant joins or starts the session.
 * @param props.onRunDoctor - Called to run a connection check after a join error.
 * @param props.touchUrl - The endpoint that the waiting room polls for the session state.
 * @param props.backUrl - The URL that the back button links to.
 * @returns The lobby screen for the current session and payment state.
 */
export default function CallLobby({
    classroom,
    role,
    driver,
    previewOnly,
    secureContext,
    secureUrl,
    joining,
    phase,
    error,
    notice,
    doctor,
    doctorBusy,
    sessionState,
    sessionTitle,
    sessionDescription,
    sessionStartsAt,
    payment,
    schoolId,
    schoolIdRequired,
    schoolIdLabel,
    onJoin,
    onRunDoctor,
    touchUrl,
    backUrl,
}: CallLobbyProps) {
    const startsAt = formatMoment(sessionStartsAt);
    const schoolForm = useForm({ school_id: schoolId ?? '' });

    function saveSchoolId(event: FormEvent): void {
        event.preventDefault();
        schoolForm.post(routes.callSchoolId(classroom.id), { preserveScroll: true });
    }

    if (role === 'participant' && schoolIdRequired && (schoolId === null || schoolId.trim() === '')) {
        return (
            <div className="flex min-h-0 flex-1 items-center justify-center px-4 py-8">
                <div className="lobby-in w-full max-w-md rounded-xl border border-stage-line bg-stage-raised p-6 shadow-stage">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-stage-live/15 text-stage-live">
                            <ShieldCheck size={17} aria-hidden="true" />
                        </span>
                        <p className="text-[11.5px] font-medium text-stage-ink/55">One more step before you join</p>
                    </div>

                    <h1 className="mt-3 text-[22px] font-semibold tracking-[-0.02em] text-stage-ink">
                        {schoolIdLabel}
                    </h1>
                    <p className="mt-2 text-[13px] leading-relaxed text-stage-ink/65">
                        {classroom.instructor ?? 'Your instructor'} requires this identifier before you can enter{' '}
                        {classroom.name}. It is saved on your class membership and used only for this class.
                    </p>

                    <form onSubmit={saveSchoolId} className="mt-5 flex flex-col gap-3">
                        <label className="text-[11.5px] font-medium text-stage-ink/55" htmlFor="school-id">
                            {schoolIdLabel}
                        </label>
                        <input
                            id="school-id"
                            value={schoolForm.data.school_id}
                            onChange={(event) => schoolForm.setData('school_id', event.target.value)}
                            disabled={schoolForm.processing}
                            autoComplete="off"
                            className="h-10 rounded-lg border border-stage-line bg-stage-ink/5 px-3 text-[13px] text-stage-ink outline-none focus:border-stage-live"
                            placeholder="e.g. 2024-01873"
                            autoFocus
                        />
                        {schoolForm.errors.school_id !== undefined ? (
                            <p className="text-[12px] text-stage-danger" role="alert">
                                {schoolForm.errors.school_id}
                            </p>
                        ) : null}

                        <button type="submit" disabled={schoolForm.processing} className="join-button w-full">
                            {schoolForm.processing ? (
                                <Spinner size={16} className="animate-spin" aria-hidden="true" />
                            ) : null}
                            {schoolForm.processing ? 'Saving…' : 'Save and continue'}
                            {schoolForm.processing ? null : <ArrowRight size={16} weight="bold" aria-hidden="true" />}
                        </button>
                    </form>

                    <Link href={backUrl} className="mt-3 flex items-center justify-center gap-1.5 text-[12px] text-stage-ink/50 transition hover:text-stage-ink">
                        <ArrowLeft size={13} aria-hidden="true" />
                        Back to my classes
                    </Link>
                </div>
            </div>
        );
    }

    if (role === 'participant' && payment.required && !payment.can_access) {
        return (
            <div className="flex min-h-0 flex-1 items-center justify-center px-4 py-8">
                <div className="lobby-in w-full max-w-md rounded-xl border border-stage-line bg-stage-raised p-6 shadow-stage">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-stage-warn/15 text-stage-warn">
                            <LockSimple size={17} aria-hidden="true" />
                        </span>
                        <p className="text-[11.5px] font-medium text-stage-ink/55">Paid course. The live room is locked.</p>
                    </div>

                    <h1 className="mt-3 text-[22px] font-semibold tracking-[-0.02em] text-stage-ink">
                        {sessionTitle ?? classroom.name}
                    </h1>

                    {startsAt !== null ? (
                        <p className="mt-1.5 text-[13px] text-stage-ink/55">
                            {startsAt}
                            {classroom.instructor !== null ? ` · ${classroom.instructor}` : ''}
                        </p>
                    ) : null}

                    {sessionDescription !== null ? (
                        <p className="mt-3 whitespace-pre-line text-[13px] leading-relaxed text-stage-ink/65">
                            {sessionDescription}
                        </p>
                    ) : null}

                    <div className="mt-4 rounded-lg border border-stage-ink/10 bg-stage-ink/5 px-3 py-2.5">
                        <p className="text-[12.5px] leading-relaxed text-stage-ink/70">
                            The class key gets you into the class, but the live room is for paid students. Pay{' '}
                            <span className="font-semibold text-stage-ink">{payment.price_label}</span> and your
                            instructor will unlock the room once the payment is confirmed.
                        </p>
                        {payment.payment_instructions !== null ? (
                            <p className="mt-2 whitespace-pre-line text-[12px] leading-relaxed text-stage-ink/55">
                                {payment.payment_instructions}
                            </p>
                        ) : null}
                        {payment.status === 'pending' ? (
                            <p className="mt-2 text-[12px] font-medium text-stage-warn">
                                Payment submitted. Waiting for your instructor to confirm it.
                            </p>
                        ) : null}
                    </div>

                    <div className="mt-5 flex flex-col gap-2">
                        {payment.can_checkout && payment.course_id !== null ? (
                            <button
                                type="button"
                                onClick={() => router.post(routes.student.courseCheckout(payment.course_id!), {}, { preserveScroll: true })}
                                className="join-button w-full"
                            >
                                Pay {payment.price_label} by card
                                <ArrowRight size={16} weight="bold" aria-hidden="true" />
                            </button>
                        ) : null}

                        {payment.payment_url !== null ? (
                            <a
                                href={payment.payment_url}
                                target="_blank"
                                rel="noreferrer"
                                className={payment.can_checkout ? 'btn btn-outline w-full' : 'join-button w-full'}
                            >
                                Pay via payment link
                                <ArrowRight size={16} weight="bold" aria-hidden="true" />
                            </a>
                        ) : null}

                        {payment.course_id !== null && payment.status !== 'pending' ? (
                            <button
                                type="button"
                                onClick={() => router.post(routes.student.coursePaymentSubmit(payment.course_id!), {}, { preserveScroll: true })}
                                className="btn btn-outline w-full"
                            >
                                I have paid
                            </button>
                        ) : null}

                        <Link href={backUrl} className="btn btn-quiet w-full">
                            <ArrowLeft size={16} aria-hidden="true" />
                            Back to my classes
                        </Link>
                    </div>
                </div>
            </div>
        );
    }

    if (role === 'participant' && sessionState === 'waiting') {
        return (
            <WaitingRoom
                title={sessionTitle}
                description={sessionDescription}
                startsAt={startsAt}
                host={classroom.instructor}
                touchUrl={touchUrl}
                onJoin={onJoin}
                onEnded={() => undefined}
            />
        );
    }

    if (role === 'participant' && (sessionState === 'passed' || sessionState === 'none')) {
        const ended = sessionState === 'passed';

        return (
            <div className="flex min-h-0 flex-1 items-center justify-center px-4 py-8">
                <div className="lobby-in w-full max-w-md rounded-xl border border-stage-line bg-stage-raised p-6 shadow-stage">
                    <p className="text-[11.5px] font-medium text-stage-ink/55">
                        {ended ? 'This session has ended' : 'No session has been announced yet.'}
                    </p>
                    <h1 className="mt-2.5 text-[22px] font-semibold tracking-[-0.02em] text-stage-ink">
                        {ended ? 'You cannot rejoin it.' : 'There is nothing to join yet.'}
                    </h1>
                    <p className="mt-2 text-[13px] leading-relaxed text-stage-ink/65">
                        {ended
                            ? 'The lesson you were waiting for is over. Sessions are kept on the class page, but a finished one cannot be entered again.'
                            : `${classroom.instructor ?? 'Your instructor'} has not announced a session for this class yet. As soon as one is scheduled, you can wait in the room and join the moment it opens.`}
                    </p>
                    <Link href={backUrl} className="join-button mt-5 w-full">
                        <ArrowLeft size={16} aria-hidden="true" />
                        Back to my classes
                    </Link>
                </div>
            </div>
        );
    }

    return (
        <div className="flex min-h-0 flex-1 items-center justify-center px-4 py-8">
            <div className="lobby-in w-full max-w-md rounded-xl border border-stage-line bg-stage-raised p-5 shadow-stage">
                <p className="text-[11.5px] font-medium text-stage-ink/45">
                    {role === 'host' ? 'You are teaching this class' : 'You are joining as a student'}
                </p>
                <h1 className="mt-2 text-[22px] font-semibold tracking-[-0.02em] text-stage-ink">{classroom.name}</h1>
                <p className="mt-1 text-[13px] text-stage-ink/55">
                    {[classroom.course, classroom.instructor].filter(Boolean).join(' · ') || 'Live class'}
                </p>

                {sessionDescription !== null ? (
                    <p className="mt-3 whitespace-pre-line rounded-lg border border-stage-ink/10 bg-stage-ink/5 px-3 py-2 text-[12px] leading-relaxed text-stage-ink/65">
                        {sessionDescription}
                    </p>
                ) : null}

                {role === 'host' && startsAt !== null && sessionState === 'waiting' ? (
                    <p className="mt-4 rounded-lg border border-stage-ink/10 bg-stage-ink/5 px-3 py-2 text-[12px] leading-relaxed text-stage-ink/70">
                        <span className="font-semibold text-stage-ink">Session scheduled for {startsAt}.</span> Starting the
                        room opens it for everyone who is waiting.
                    </p>
                ) : null}

                <ul className="mt-5 space-y-2 text-[12px] leading-relaxed text-stage-ink/65">
                    <li className="flex items-start gap-2">
                        <Users size={15} className="mt-0.5 shrink-0 text-stage-ink/40" aria-hidden="true" />
                        {role === 'host'
                            ? 'Everyone in the class hears one group call. Your microphone starts on; students ask to talk.'
                            : 'Everyone in the class hears one group call. You join muted and listen until the instructor lets you talk.'}
                    </li>
                    <li className="flex items-start gap-2">
                        <HandPalm size={15} className="mt-0.5 shrink-0 text-stage-ink/40" aria-hidden="true" />
                        {role === 'host'
                            ? 'Raised hands appear in the header and Participants; allow a student to open their microphone.'
                            : 'Raise your hand to ask to talk. The instructor opens your microphone for this call only.'}
                    </li>
                    <li className="flex items-start gap-2">
                        <Sparkle size={15} className="mt-0.5 shrink-0 text-stage-ink/40" aria-hidden="true" />
                        Nothing you draw is saved. Drawings belong to this room and disappear when it ends. The
                        PDFs attached to the class stay.
                    </li>
                </ul>

                {previewOnly ? (
                    <p className="mt-4 rounded-lg border border-stage-warn/40 bg-stage-warn/10 px-3 py-2 text-[11px] leading-relaxed text-stage-warn">
                        No <span className="font-semibold">{driver}</span> call server is configured. The board is running
                        in local preview. Tabs on this device share the board, and voice is not available.
                    </p>
                ) : null}

                {error !== null ? (
                    <div className="mt-4 space-y-2">
                        <p className="rounded-lg border border-stage-danger/40 bg-stage-danger/10 px-3 py-2 text-[12px] leading-relaxed text-stage-danger" role="alert">
                            {error}
                        </p>
                        <button
                            type="button"
                            onClick={onRunDoctor}
                            disabled={doctorBusy}
                            className="text-[11px] font-semibold text-stage-ink/60 underline underline-offset-2 transition hover:text-stage-ink"
                        >
                            {doctorBusy ? 'Checking the connection…' : 'Run a connection check'}
                        </button>
                        {doctor !== null ? <DoctorReportView report={doctor} /> : null}
                    </div>
                ) : null}

                {error === null && notice !== null ? (
                    <p className="mt-4 rounded-lg border border-stage-ink/10 bg-stage-ink/5 px-3 py-2 text-[12px] leading-relaxed text-stage-ink/70">
                        {notice}
                    </p>
                ) : null}

                <button
                    type="button"
                    onClick={onJoin}
                    disabled={joining}
                    className={cn('join-button mt-5 w-full', joining && 'is-busy')}
                >
                    {joining ? <Spinner size={16} className="animate-spin" aria-hidden="true" /> : null}
                    {joining
                        ? (phase === null ? 'Joining…' : JOIN_PHASE_LABEL[phase])
                        : role === 'host' && sessionState === 'waiting'
                          ? 'Start the session'
                          : 'Join the call'}
                    {joining ? null : <ArrowRight size={16} weight="bold" aria-hidden="true" />}
                </button>

                {!secureContext && secureUrl !== null ? (
                    <a
                        href={secureUrl}
                        className="mt-3 flex items-start gap-2 rounded-lg border border-stage-warn/40 bg-stage-warn/10 px-3 py-2 text-[11px] leading-relaxed text-stage-warn"
                    >
                        <ShieldCheck size={15} className="mt-0.5" aria-hidden="true" />
                        This page is not on a secure origin, so the browser will not open a microphone. Open the{' '}
                        <span className="font-semibold">https</span> version of this page to join with voice.
                    </a>
                ) : null}

                <p className="mt-3 text-center text-[10px] text-stage-ink/30">
                    {driver} · room {classroom.join_code}
                </p>
            </div>
        </div>
    );
}
