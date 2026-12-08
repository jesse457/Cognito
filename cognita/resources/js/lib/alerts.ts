import { router } from '@inertiajs/react';
import Swal from 'sweetalert2';
import { routes } from '@/lib/routes';

/**
 * The sign-out confirmation.
 *
 * SweetAlert2 gives us a focused, animated dialog without pulling a modal
 * framework into the app. It is themed from the current document so it is
 * light or dark with the rest of the product, and the buttons reuse the
 * product's control classes.
 */
export async function confirmSignOut(): Promise<boolean> {
    const dark = document.documentElement.classList.contains('dark');

    const result = await Swal.fire({
        title: 'Sign out?',
        text: 'You will need to sign in again to get back to your classes.',
        icon: 'warning',
        iconColor: dark ? '#34d399' : '#00b87c',
        showCancelButton: true,
        confirmButtonText: 'Sign out',
        cancelButtonText: 'Stay signed in',
        reverseButtons: true,
        focusCancel: true,
        buttonsStyling: false,
        background: dark ? '#101820' : '#ffffff',
        color: dark ? '#edf2f6' : '#1d2939',
        backdrop: dark ? 'rgba(4, 8, 12, 0.72)' : 'rgba(29, 41, 57, 0.38)',
        customClass: {
            popup: 'cognita-swal',
            title: 'cognita-swal-title',
            htmlContainer: 'cognita-swal-text',
            actions: 'cognita-swal-actions',
            confirmButton:
                'btn btn-danger !h-9 !rounded-lg !border !border-danger/25 !bg-surface !px-3.5 !text-[13px] !font-medium !text-danger !shadow-none',
            cancelButton:
                'btn btn-outline !h-9 !rounded-lg !border !border-line-strong !bg-surface !px-3.5 !text-[13px] !font-medium !text-ink !shadow-none',
        },
        showClass: { popup: 'cognita-swal-show' },
        hideClass: { popup: 'cognita-swal-hide' },
    });

    return result.isConfirmed;
}

/** Ask, then leave if the answer was yes. */
export async function signOut(): Promise<void> {
    if (await confirmSignOut()) {
        router.post(routes.logout);
    }
}
