import { Head } from '@inertiajs/react';
import InventoryTable from '@/components/admin/InventoryTable';
import { pluralize } from '@/lib/utils';
import { routes } from '@/lib/routes';
import type { Paginated } from '@/types';

/**
 * Props for the admin courses page.
 *
 * @property courses - All courses on the platform.
 */
interface AdminCoursesProps {
    courses: Paginated<{
        id: number;
        title: string;
        description: string | null;
        instructor: string | null;
        is_paid: boolean;
        price_label: string | null;
        classrooms_count: number;
        created_at: string | null;
    }>;
    filters: { q: string };
}

/**
 * The admin courses page.
 *
 * This page lists all courses in a read-only table. Courses are created
 * by instructors.
 *
 * @param props.courses - All courses on the platform.
 * @returns The courses table.
 */
export default function AdminCourses({ courses, filters }: AdminCoursesProps) {
    return (
        <>
            <Head title="Courses" />

            <InventoryTable
                title="Courses"
                subtitle="Read-only inventory. Courses are created by the instructor who teaches them."
                count={pluralize(courses.total, 'course')}
                paginator={courses}
                initialQuery={filters.q}
                searchUrl={routes.admin.courses}
                emptyTitle="No courses yet"
                emptyBody="Instructors create courses from their own console."
                columns={[
                    {
                        header: 'Course',
                        cell: (course) => (
                            <>
                                <p className="font-medium text-ink">{course.title}</p>
                                <p className="mt-0.5 max-w-[52ch] text-xs text-ink-muted">
                                    {course.description ?? 'No description was provided.'}
                                </p>
                            </>
                        ),
                    },
                    { header: 'Instructor', cell: (course) => course.instructor ?? '—' },
                    {
                        header: 'Access',
                        cell: (course) => (course.is_paid ? `Paid · ${course.price_label}` : 'Free'),
                    },
                    { header: 'Classes', cell: (course) => course.classrooms_count, numeric: true },
                    { header: 'Created', cell: (course) => course.created_at ?? '—', numeric: true },
                ]}
            />
        </>
    );
}
