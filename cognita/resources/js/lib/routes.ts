/**
 * Application route paths and path builders.
 *
 * The paths mirror routes/web.php.
 *
 * @property welcome - Path to the welcome page.
 * @property login - Path to the sign-in page.
 * @property register - Path to the registration page.
 * @property googleRedirect - Path to start Google sign-in.
 * @property logout - Path for signing out.
 * @property dashboard - Path to the main dashboard.
 * @property profile - Path to the signed-in user's profile page.
 * @property join - Path to the page for joining a class.
 * @property admin - Paths for administrator pages.
 * @property instructor - Paths for instructor pages.
 * @property student - Paths for student pages.
 * @property courseMaterial - Builds the path for a course material.
 * @property call - Builds the path for a class call.
 * @property board - Builds the path for a class board.
 */
export const routes = {
    welcome: '/',
    login: '/login',
    register: '/register',
    googleRedirect: '/auth/google/redirect',
    passwordRequest: '/forgot-password',
    passwordEmail: '/forgot-password',
    passwordReset: (token: string, email?: string) =>
        `/reset-password/${encodeURIComponent(token)}${email === undefined || email === '' ? '' : `?email=${encodeURIComponent(email)}`}`,
    passwordStore: '/reset-password',
    logout: '/logout',
    dashboard: '/dashboard',
    profile: '/profile',
    profileUpdate: '/profile',
    profilePassword: '/profile/password',
    profileAvatar: '/profile/avatar',
    notifications: '/notifications',
    notificationsReadAll: '/notifications/read-all',
    notificationsRead: (id: string) => `/notifications/${id}/read`,
    join: '/join',

    admin: {
        dashboard: '/admin',
        users: '/admin/users',
        usersInvite: '/admin/users/invite',
        courses: '/admin/courses',
        classrooms: '/admin/classrooms',
        user: (id: number) => `/admin/users/${id}`,
        userDestroy: (id: number) => `/admin/users/${id}`,
        userRole: (id: number) => `/admin/users/${id}/role`,
        usersResendInvitation: (id: number) => `/admin/users/${id}/resend-invitation`,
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
        assignmentStore: '/instructor/assignments',
        assignment: (id: number) => `/instructor/assignments/${id}`,
        assignmentUpdate: (id: number) => `/instructor/assignments/${id}`,
        assignmentDestroy: (id: number) => `/instructor/assignments/${id}`,
        assignmentBrief: (id: number) => `/instructor/assignments/${id}/brief`,
        assignmentDocument: (assignmentId: number, documentId: number) =>
            `/instructor/assignments/${assignmentId}/documents/${documentId}`,
        assignmentGrade: (assignmentId: number, submissionId: number) =>
            `/instructor/assignments/${assignmentId}/submissions/${submissionId}`,
        assignmentFile: (assignmentId: number, submissionId: number) =>
            `/instructor/assignments/${assignmentId}/submissions/${submissionId}/file`,
        assignmentSubmissionDocument: (assignmentId: number, submissionId: number, documentId: number) =>
            `/instructor/assignments/${assignmentId}/submissions/${submissionId}/documents/${documentId}`,
        courseMaterials: (id: number) => `/instructor/courses/${id}/materials`,
        courseMaterial: (courseId: number, materialId: number) =>
            `/instructor/courses/${courseId}/materials/${materialId}`,
        students: '/instructor/students',
        attendance: '/instructor/attendance',
        classrooms: '/instructor/classes',
        classroomStore: '/instructor/classes',
        classroom: (id: number) => `/instructor/classes/${id}`,
        classroomUpdate: (id: number) => `/instructor/classes/${id}`,
        classroomDestroy: (id: number) => `/instructor/classes/${id}`,
        courseStore: '/instructor/courses',
        courseUpdate: (id: number) => `/instructor/courses/${id}`,
        courseDestroy: (id: number) => `/instructor/courses/${id}`,
        sectionStore: (courseId: number) => `/instructor/courses/${courseId}/sections`,
        sectionUpdate: (id: number) => `/instructor/sections/${id}`,
        sectionDestroy: (id: number) => `/instructor/sections/${id}`,
        lessonStore: (sectionId: number) => `/instructor/sections/${sectionId}/lessons`,
        lessonUpdate: (id: number) => `/instructor/lessons/${id}`,
        lessonDestroy: (id: number) => `/instructor/lessons/${id}`,
        lessonAssessmentStore: (id: number) => `/instructor/lessons/${id}/assessment`,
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
        classroomAttendanceSession: (id: number, sessionId?: number) =>
            `/instructor/classes/${id}/attendance?mode=session${sessionId === undefined ? '' : `&session_id=${sessionId}`}`,
        classroomAttendanceAggregate: (id: number) =>
            `/instructor/classes/${id}/attendance?mode=aggregate`,
        attendanceSessionExport: (classroomId: number, format: 'xlsx' | 'pdf', sessionId: number) =>
            `/instructor/classes/${classroomId}/attendance/export/${format}?mode=session&session_id=${sessionId}`,
        attendanceAggregateExport: (classroomId: number, format: 'xlsx' | 'pdf') =>
            `/instructor/classes/${classroomId}/attendance/export/${format}?mode=aggregate`,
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
        assignmentDocument: (assignmentId: number, documentId: number) =>
            `/student/assignments/${assignmentId}/documents/${documentId}`,
        assignmentSubmit: (id: number) => `/student/assignments/${id}/submit`,
        assignmentFile: (id: number) => `/student/assignments/${id}/file`,
        assignmentSubmissionDocument: (assignmentId: number, documentId: number) =>
            `/student/assignments/${assignmentId}/submission/documents/${documentId}`,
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
    courseMaterialDownload: (id: number) => `/course-materials/${id}?download=1`,
    call: (classroomId: number) => `/classes/${classroomId}/call`,
    callSessionSchedule: (classroomId: number) => `/classes/${classroomId}/call/session/schedule`,
    callSessionStart: (classroomId: number) => `/classes/${classroomId}/call/session/start`,
    callSessionTouch: (classroomId: number) => `/classes/${classroomId}/call/session/touch`,
    callSessionLeave: (classroomId: number) => `/classes/${classroomId}/call/session/leave`,
    callSessionRestart: (classroomId: number) => `/classes/${classroomId}/call/session/restart`,
    callSessionEnd: (classroomId: number) => `/classes/${classroomId}/call/session/end`,
    callBoardStrokes: (classroomId: number) => `/classes/${classroomId}/call/board/strokes`,
    callAttendancePing: (classroomId: number, attendanceId: number) =>
        `/classes/${classroomId}/call/attendance/${attendanceId}/ping`,
    callAttendanceLeave: (classroomId: number, attendanceId: number) =>
        `/classes/${classroomId}/call/attendance/${attendanceId}/leave`,
    callToken: (classroomId: number) => `/classes/${classroomId}/call/token`,
    callSchoolId: (classroomId: number) => `/classes/${classroomId}/call/school-id`,
    callParticipantRemove: (classroomId: number, identity: string) =>
        `/classes/${classroomId}/call/participants/${encodeURIComponent(identity)}/remove`,
    callParticipantPermission: (classroomId: number, identity: string) =>
        `/classes/${classroomId}/call/participants/${encodeURIComponent(identity)}/permission`,
    board: (classroomId: number) => `/classes/${classroomId}/board`,
    boardDocumentStore: (classroomId: number) => `/classes/${classroomId}/board/document`,
    boardDocumentDestroy: (classroomId: number) => `/classes/${classroomId}/board/document`,
    boardDocumentCurrent: (classroomId: number) => `/classes/${classroomId}/board/document`,
    boardDocumentShow: (classroomId: number, documentId: number) =>
        `/classes/${classroomId}/board/documents/${documentId}`,
    boardDocumentPresent: (classroomId: number, documentId: number) =>
        `/classes/${classroomId}/board/documents/${documentId}/present`,
    callPolls: (classroomId: number) => `/classes/${classroomId}/call/polls`,
    callPollRespond: (classroomId: number, pollId: number) =>
        `/classes/${classroomId}/call/polls/${pollId}/respond`,
    callPollClose: (classroomId: number, pollId: number) =>
        `/classes/${classroomId}/call/polls/${pollId}/close`,

};
