import { cn } from '@/lib/utils';

/**
 * A chip that shows the role of an account.
 *
 * @param props - The account role.
 * @param props.role - The role name. Admin, instructor, and student are shown with their labels. Other values are shown as Student.
 * @returns The role chip element.
 */
export default function RoleChip({ role }: { role: string }) {
    const label = role === 'admin' ? 'Admin' : role === 'instructor' ? 'Instructor' : 'Student';

    return (
        <span
            className={cn(
                'chip',
                role === 'admin' ? 'chip-brand' : role === 'instructor' ? 'chip-live' : 'chip-neutral',
            )}
        >
            {label}
        </span>
    );
}
