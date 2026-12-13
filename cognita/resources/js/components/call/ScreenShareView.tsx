import { MonitorArrowUp } from '@phosphor-icons/react';
import { useEffect, useRef } from 'react';
import type { CallParticipant } from '@/realtime';

/**
 * Shows a participant's shared screen in a video element.
 *
 * The transport provides a MediaStreamTrack for the shared screen. This
 * component does not import the call SDK. The video element is muted
 * because shared audio, when the browser captures it, is sent as a separate
 * audio track and played by the transport. The size at which the shared
 * screen is drawn is reported to the caller. The transport uses that size
 * to request a video size that fits the display.
 *
 * @param props - The sharing participant and the size callback.
 * @param props.participant - The participant who is sharing their screen.
 * @param props.onSize - Called with the width and height in CSS pixels when the drawn size is known and whenever it changes.
 * @returns The shared screen element.
 */
export default function ScreenShareView({
    participant,
    onSize,
}: {
    participant: CallParticipant;
    onSize?: (width: number, height: number) => void;
}) {
    const video = useRef<HTMLVideoElement | null>(null);
    const track = participant.screenShare;

    useEffect(() => {
        const element = video.current;

        if (element === null || track === null) {
            return;
        }

        element.srcObject = new MediaStream([track]);
        void element.play().catch(() => {});

        return () => {
            element.srcObject = null;
        };
    }, [track]);

    // Report the size when the element is first drawn and whenever its size
    // changes. ResizeObserver also detects size changes from rotating the
    // device or opening a panel, which a window resize listener does not detect.
    useEffect(() => {
        const element = video.current;

        if (element === null || onSize === undefined) {
            return;
        }

        const report = (): void => {
            const rect = element.getBoundingClientRect();

            if (rect.width > 0 && rect.height > 0) {
                onSize(rect.width, rect.height);
            }
        };

        report();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(report);
        observer.observe(element);

        return () => observer.disconnect();
    }, [onSize, track]);

    return (
        <div
            data-screen-stage
            className="relative flex min-h-0 w-full flex-1 items-center justify-center overflow-hidden rounded-2xl border border-stage-line bg-black shadow-[0_18px_60px_rgba(0,0,0,0.35)]"
        >
            <video ref={video} autoPlay playsInline muted className="h-full w-full object-contain" />

            <span className="absolute top-2 left-2 inline-flex max-w-[calc(100%-1rem)] items-center gap-1.5 truncate rounded-full bg-stage/75 px-2.5 py-1 text-[11px] font-medium text-stage-ink/90 backdrop-blur sm:top-3 sm:left-3">
                <MonitorArrowUp size={13} weight="fill" className="shrink-0" aria-hidden="true" />
                <span className="truncate">
                    {participant.name}
                    {participant.isLocal ? ' (you)' : ''} is sharing
                </span>
            </span>
        </div>
    );
}
