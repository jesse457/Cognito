import { Head } from '@inertiajs/react';
import InventoryTable from '@/components/admin/InventoryTable';
import { pluralize } from '@/lib/utils';
import { routes } from '@/lib/routes';
import type { Paginated } from '@/types';

/**
 * Props for the admin classes page.
 *
 * @property classrooms - All classes on the platform.
 */
interface AdminClassroomsProps {
    classrooms: Paginated<{
        id: number;
        name: string;
        course: string | null;
        instructor: string | null;
        members: number;
        created_at: string | null;
    }>;
    filters: { q: string };
}

/**
 * The admin classes page.
 *
 * This page lists all classes in a read-only table. Classes are created
 * by instructors.
 *
 * @param props.classrooms - All classes on the platform.
 * @returns The classes table.
 */
export default function AdminClassrooms({ classrooms, filters }: AdminClassroomsProps) {
    return (
        <>
            <Head title="Classes" />

            <InventoryTable
                title="Classes"
                subtitle="Read-only inventory of live classes. Each one is a group call plus a shared board, opened by its instructor."
                count={pluralize(classrooms.total, 'class')}
                paginator={classrooms}
                initialQuery={filters.q}
                searchUrl={routes.admin.classrooms}
                emptyTitle="No classes yet"
                emptyBody="Instructors create classes from their own console."
                columns={[
                    {
                        header: 'Class',
                        cell: (classroom) => <span className="font-medium text-ink">{classroom.name}</span>,
                    },
                    { header: 'Course', cell: (classroom) => classroom.course ?? '—' },
                    { header: 'Instructor', cell: (classroom) => classroom.instructor ?? '—' },
                    { header: 'Students', cell: (classroom) => classroom.members, numeric: true },
                    { header: 'Created', cell: (classroom) => classroom.created_at ?? '—', numeric: true },
                ]}
            />
        </>
    );
}
