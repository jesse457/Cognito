/**
 * The app's route table, kept in one small file instead of a generated client.
 * Paths mirror routes/web.php.
 */
export const routes = {
    welcome: '/',
    login: '/login',
    register: '/register',
    logout: '/logout',
    dashboard: '/dashboard',
    profile: '/profile',
    join: '/join',

    admin: {
        dashboard: '/admin',
        users: '/admin/users',
        courses: '/admin/courses',
        classrooms: '/admin/classrooms',
        user: (id: number) => `/admin/users/${id}`,
        userRole: (id: number) => `/admin/users/${id}/role`,
        assistant: '/admin/assistant',
        assistantChat: '/admin/assistant/chat',
    },

    instructor: {
        dashboard: '/instructor',
        payouts: '/instructor/payouts',
        payoutsWithdraw: '/instructor/payouts/withdraw',
        payoutsOnboarding: '/instructor/payouts/onboarding',
        courses: '/instructor/courses',
        course: (id: number) => `/instructor/courses/${id}`,
        courseSections: (id: number) => `/instructor/courses/${id}/sections`,
        section: (id: number) => `/instructor/sections/${id}`,
        sectionLessons: (id: number) => `/instructor/sections/${id}/lessons`,
        sectionQuestions: (id: number) => `/instructor/sections/${id}/questions`,
        sectionQuestionsGenerate: (id: number) => `/instructor/sections/${id}/questions/generate`,
        lesson: (id: number) => `/instructor/lessons/${id}`,
        lessonAssessment: (id: number) => `/instructor/lessons/${id}/assessment`,
        courseEdit: (id: number) => `/instructor/courses/${id}/edit`,
        courseReorder: (id: number) => `/instructor/courses/${id}/reorder`,
        editorImage: (courseId: number, lessonId: number) =>
            `/instructor/courses/${courseId}/lessons/${lessonId}/editor-image`,
        assignments: '/instructor/assignments',
        assignment: (id: number) => `/instructor/assignments/${id}`,
        assignmentBrief: (id: number) => `/instructor/assignments/${id}/brief`,
        assignmentGrade: (assignmentId: number, submissionId: number) =>
            `/instructor/assignments/${assignmentId}/submissions/${submissionId}`,
        assignmentFile: (assignmentId: number, submissionId: number) =>
            `/instructor/assignments/${assignmentId}/submissions/${submissionId}/file`,
        courseMaterials: (id: number) => `/instructor/courses/${id}/materials`,
        courseMaterial: (courseId: number, materialId: number) =>
            `/instructor/courses/${courseId}/materials/${materialId}`,
        students: '/instructor/students',
        attendance: '/instructor/attendance',
        classrooms: '/instructor/classes',
        classroom: (id: number) => `/instructor/classes/${id}`,
        assignmentCreate: (classroomId: number) => `/instructor/classes/${classroomId}/assignments/new`,
        classroomKey: (id: number) => `/instructor/classes/${id}/key`,
        classMaterials: (id: number) => `/instructor/classes/${id}/materials`,
        classMaterial: (classroomId: number, documentId: number) =>
            `/instructor/classes/${classroomId}/materials/${documentId}`,
        classroomAttendance: (id: number, date?: string) =>
            `/instructor/classes/${id}/attendance${date === undefined ? '' : `?date=${encodeURIComponent(date)}`}`,
        studentDrawing: (classroomId: number, studentId: number) =>
            `/instructor/classes/${classroomId}/students/${studentId}/drawing`,
        studentPayment: (classroomId: number, studentId: number) =>
            `/instructor/classes/${classroomId}/students/${studentId}/payment`,
        assistant: '/instructor/assistant',
        assistantChat: '/instructor/assistant/chat',
        attendanceExport: (classroomId: number, format: 'xlsx' | 'pdf', date: string) =>
            `/instructor/classes/${classroomId}/attendance/export/${format}?date=${encodeURIComponent(date)}`,
    },

    student: {
        home: '/student',
        classrooms: '/student/classes',
        classroom: (id: number) => `/student/classes/${id}`,
        attendance: '/student/attendance',
        materials: '/student/materials',
        assignments: '/student/assignments',
        assignment: (id: number) => `/student/assignments/${id}`,
        assignmentBrief: (id: number) => `/student/assignments/${id}/brief`,
        assignmentSubmit: (id: number) => `/student/assignments/${id}/submit`,
        assignmentFile: (id: number) => `/student/assignments/${id}/file`,
        courses: '/student/courses',
        course: (id: number) => `/student/courses/${id}`,
        courseEnroll: (id: number) => `/student/courses/${id}/enroll`,
        coursePayment: (id: number) => `/student/courses/${id}/payment`,
        coursePaymentSubmit: (id: number) => `/student/courses/${id}/payment`,
        courseCheckout: (id: number) => `/student/courses/${id}/checkout`,
        lesson: (id: number) => `/student/lessons/${id}`,
        lessonTutor: (id: number) => `/student/lessons/${id}/tutor`,
        assistant: '/student/assistant',
        assistantChat: '/student/assistant/chat',
        assessment: {
            show: (lessonId: number) => `/student/lessons/${lessonId}/assessment`,
            submit: (lessonId: number) => `/student/lessons/${lessonId}/assessment`,
        },
    },

    courseMaterial: (id: number) => `/course-materials/${id}`,
    call: (classroomId: number) => `/classes/${classroomId}/call`,
    callSessionSchedule: (classroomId: number) => `/classes/${classroomId}/call/session/schedule`,
    callSessionStart: (classroomId: number) => `/classes/${classroomId}/call/session/start`,
    callToken: (classroomId: number) => `/classes/${classroomId}/call/token`,
    callParticipantRemove: (classroomId: number, identity: string) =>
        `/classes/${classroomId}/call/participants/${encodeURIComponent(identity)}/remove`,
    callParticipantPermission: (classroomId: number, identity: string) =>
        `/classes/${classroomId}/call/participants/${encodeURIComponent(identity)}/permission`,
    board: (classroomId: number) => `/classes/${classroomId}/board`,
    callPolls: (classroomId: number) => `/classes/${classroomId}/call/polls`,
    callPollRespond: (classroomId: number, pollId: number) =>
        `/classes/${classroomId}/call/polls/${pollId}/respond`,
    callPollClose: (classroomId: number, pollId: number) =>
        `/classes/${classroomId}/call/polls/${pollId}/close`,

};
