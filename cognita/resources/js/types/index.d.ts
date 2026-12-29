/** Board surface: the blank canvas, or an uploaded PDF document. */
export type BoardSurface = 'canvas' | 'pdf';

/**
 * A PDF document attached to a board.
 *
 * @property id - The document identifier.
 * @property name - The document file name.
 * @property classroom_id - The classroom the document belongs to, used to build the document path.
 * @property pages - The number of pages in the document.
 * @property size - The document size, in bytes.
 */
export interface BoardDocument {
    id: number;
    name: string;
    classroom_id: number;
    pages: number;
    size: number;
}

/**
 * A summary of a PDF document available to a board.
 *
 * @property active - Whether this document is the current board document.
 */
export interface BoardDocumentSummary extends BoardDocument {
    active: boolean;
}

/** Tool used to draw a board stroke. */
export type BoardTool =
    | 'pen'
    | 'marker'
    | 'eraser'
    | 'laser'
    | 'spotlight'
    | 'rect'
    | 'ellipse'
    | 'line'
    | 'arrow'
    | 'triangle'
    | 'diamond'
    | 'pentagon'
    | 'hexagon'
    | 'star'
    | 'text'
    | 'fill';

/**
 * A single stroke on the shared board.
 *
 * Freehand tools use all points. Shape and line tools use the first and last
 * points as endpoints. Text tools use the first point as the anchor and store
 * the text in the text property.
 *
 * @property id - The stroke identifier.
 * @property tool - The tool used to draw the stroke.
 * @property color - The stroke color.
 * @property width - The stroke width.
 * @property surface - The surface on which the stroke was drawn.
 * @property page - The page on which the stroke was drawn.
 * @property points - Coordinates of the stroke points.
 * @property fill - Fill color for a closed shape stroke, or undefined for no fill.
 * @property text - Text content for a text stroke.
 * @property at - Creation time for a laser stroke, used to expire it.
 * @property by - Identity of the participant who drew the stroke.
 */
export interface BoardStroke {
    id: number;
    tool: BoardTool;
    color: string;
    fill?: string;
    width: number;
    surface: BoardSurface;
    page: number;
    points: Array<[number, number]>;
    text?: string;
    at?: number;
    by?: string;
}

/**
 * The state of a shared board.
 *
 * @property surface - The current board surface.
 * @property title - The board title.
 * @property document - The current PDF document, or null when the canvas is shown.
 * @property documents - PDF documents available to the board.
 * @property page - The current page on the current surface.
 * @property pages - The number of pages on the current surface.
 * @property pdfPage - The page to show when the PDF surface is selected again.
 * @property allowedDrawerIds - Identifiers of students who may draw.
 * @property session - The live session the board belongs to, or null when no
 *   session is live.
 * @property strokes - Strokes on the board. The server returns an empty array
 *   because strokes are not stored. Browsers in the room supply the strokes.
 */
export interface BoardState {
    surface: BoardSurface;
    title: string;
    document: BoardDocument | null;
    documents: BoardDocumentSummary[];
    page: number;
    pages: number;
    pdfPage: number;
    allowedDrawerIds: number[];
    session: string | null;
    strokes: BoardStroke[];
}

/**
 * A student on a class roster.
 *
 * @property id - The student identifier.
 * @property name - The student display name.
 * @property can_draw - Whether the student may draw on the board.
 */
export interface RoomStudent {
    id: number;
    name: string;
    /** Display name in this class; includes the school ID when the class collects one, e.g. "Jane Doe (SCH-123)". */
    display_name?: string;
    school_id?: string | null;
    can_draw: boolean;
}

/**
 * A comment sent during a call.
 *
 * Comments are not stored.
 *
 * @property id - The comment identifier.
 * @property body - The comment text.
 * @property at - The time the comment was sent, in milliseconds.
 * @property senderName - The sender display name.
 * @property mine - Whether the local user sent the comment.
 */
export interface CommentEntry {
    id: string;
    body: string;
    at: number;
    senderName: string;
    mine: boolean;
}

/**
 * An option in a poll.
 *
 * @property id - The option identifier.
 * @property label - The option display label.
 * @property count - The number of responses for this option.
 */
export interface PollOptionView {
    id: number;
    label: string;
    count: number;
}

/**
 * A response to a poll.
 *
 * @property option_id - The selected option identifier, or null for an open response.
 * @property body - The free-text response body, or null when an option was selected.
 */
export interface PollResponseView {
    option_id: number | null;
    body: string | null;
}

/**
 * A poll in a live class, formatted for the call panel.
 *
 * @property id - The poll identifier.
 * @property question - The poll question.
 * @property kind - Whether the poll accepts an open text answer or a choice.
 * @property options - The available options for a choice poll.
 * @property responses - Open-answer response texts. Empty for choice polls.
 * @property my_response - The local user response, or null when none has been sent.
 * @property total_responses - The total number of responses.
 * @property is_open - Whether responses are still accepted.
 * @property can_respond - Whether the local user may respond.
 * @property can_close - Whether the local user may close the poll.
 * @property ends_at - The time at which the poll closes.
 * @property closed_at - The time at which the poll closed, or null when open.
 * @property seconds_remaining - Seconds until the poll closes.
 * @property created_at - The time at which the poll was created.
 */
export interface PollView {
    id: number;
    question: string;
    kind: 'open' | 'choice';
    options: PollOptionView[];
    responses: string[];
    my_response: PollResponseView | null;
    total_responses: number;
    is_open: boolean;
    can_respond: boolean;
    can_close: boolean;
    ends_at: string;
    closed_at: string | null;
    seconds_remaining: number;
    created_at: string;
}

/**
 * Input for creating a poll.
 *
 * @property kind - Whether the poll accepts an open text answer or a choice.
 * @property question - The poll question.
 * @property duration - How long the poll stays open, in seconds.
 * @property options - Available options for a choice poll.
 */
export interface CreatePollInput {
    kind: 'open' | 'choice';
    question: string;
    duration: number;
    options?: string[];
}

/**
 * The signed-in user provided in shared Inertia props.
 *
 * @property id - The user identifier.
 * @property name - The user display name.
 * @property email - The user email address.
 * @property role - The primary role of the account.
 * @property roles - All roles held by the account.
 * @property role_label - Display label for the primary role.
 * @property initials - Initials derived from the user name.
 */
export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'instructor' | 'student';
    roles?: string[];
    role_label: string;
    initials: string;
    avatar_url: string | null;
}

/**
 * Flash messages provided in shared Inertia props.
 *
 * @property success - The success message, or null when none was set.
 * @property error - The error message, or null when none was set.
 */
export interface FlashMessages {
    success: string | null;
    error: string | null;
}

/**
 * Props shared with every Inertia page.
 *
 * @property appName - The application name.
 * @property auth - Authentication data. user is null when signed out.
 * @property notifications - Unread notification count for the dashboard bell.
 * @property broadcasting - Reverb client settings shared by the server.
 * @property flash - Flash messages for the current request.
 * @property errors - Validation errors keyed by field name.
 */
export interface SharedProps {
    appName: string;
    auth: { user: AuthUser | null };
    notifications: { unread: number };
    broadcasting: BroadcastingConfig;
    flash: FlashMessages;
    errors: Record<string, string>;
    [key: string]: unknown;
}

/**
 * Reverb connection settings exposed to the browser.
 *
 * @property enabled - Whether a Reverb key is configured.
 * @property key - The Reverb application key, or null when not configured.
 * @property host - The Reverb websocket host, or null to use the page host.
 * @property port - The Reverb websocket port.
 * @property scheme - The websocket scheme, http or https.
 */
export interface BroadcastingConfig {
    enabled: boolean;
    key: string | null;
    host: string | null;
    port: number;
    scheme: string;
}

/**
 * One link in a paginated result.
 *
 * @property url - The page URL, or null when the page has no link.
 * @property label - The link label.
 * @property active - Whether this link is the current page.
 */
export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

/**
 * A paginated collection.
 *
 * @property data - Items on the current page.
 * @property current_page - The current page number.
 * @property last_page - The last page number.
 * @property per_page - The number of items per page.
 * @property total - The total number of items.
 * @property from - The position of the first item on the page, or null when empty.
 * @property to - The position of the last item on the page, or null when empty.
 * @property links - Pagination links for the collection.
 */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

/**
 * Summary information for a classroom.
 *
 * @property id - The classroom identifier.
 * @property name - The classroom name.
 * @property join_code - The code used to join the classroom.
 * @property course - The course name, or null when no course is linked.
 * @property instructor - The instructor name, or null when not provided.
 * @property members - The number of members in the classroom.
 */
export interface ClassroomSummary {
    id: number;
    name: string;
    join_code: string;
    course: string | null;
    instructor?: string | null;
    members: number;
}

/**
 * Summary information for a course.
 *
 * @property id - The course identifier.
 * @property title - The course title.
 * @property description - The course description, or null when none is set.
 * @property status - The publishing status of the course.
 * @property status_label - Display label for the course status.
 * @property is_private - Whether the course is hidden from the student
 *   catalogue. A private course can still be opened by its direct link.
 * @property classrooms_count - The number of classrooms in the course.
 * @property created_at - The course creation time.
 * @property is_paid - Whether the course requires payment. For a paid course,
 *   live rooms stay locked until a student payment is confirmed.
 * @property price_cents - The course price in minor currency units.
 * @property currency - The currency of the course price.
 * @property price_label - Formatted price label, or null for a free course.
 * @property payment_url - The course payment page URL, or null when unavailable.
 * @property payment_instructions - Payment instructions for the course, or null.
 */
export interface CourseSummary {
    id: number;
    title: string;
    description: string | null;
    status?: CourseStatus;
    status_label?: string;
    is_private: boolean;
    classrooms_count: number;
    created_at?: string | null;
    is_paid: boolean;
    price_cents: number;
    currency: CurrencyCode;
    price_label: string | null;
    payment_url: string | null;
    payment_instructions: string | null;
}

// Curriculum and progress types.

/** Publishing state of a course. */
export type CourseStatus = 'draft' | 'published' | 'archived';

/** Format of a lesson. */
export type LessonType = 'video' | 'article' | 'quiz';

/** Publishing state of a lesson. */
export type LessonStatus = 'draft' | 'published';

/** Progress state of a student in one lesson. */
export type LessonProgressStatus = 'not_started' | 'in_progress' | 'completed';

/** Currency codes supported for course prices. */
export type CurrencyCode = 'XAF' | 'USD' | 'EUR';

/**
 * An option for a select control.
 *
 * @property value - The option value.
 * @property label - The option display label.
 */
export interface EnumOption {
    value: string;
    label: string;
}

/**
 * A file attached to a lesson.
 *
 * @property id - The material identifier.
 * @property title - The material title.
 * @property lesson_id - The lesson identifier, or null when not attached to a lesson.
 * @property lesson_title - The lesson title, when provided.
 * @property mime_type - The media type of the file, or null when unknown.
 * @property size_label - Formatted file size label.
 * @property kind - The kind of material.
 */
export interface CourseMaterialView {
    id: number;
    title: string;
    lesson_id: number | null;
    lesson_title?: string | null;
    mime_type: string | null;
    size_label: string;
    kind: 'video' | 'image' | 'pdf' | 'document' | 'archive';
}

/**
 * A lesson in an instructor curriculum.
 *
 * @property id - The lesson identifier.
 * @property title - The lesson title.
 * @property type - The lesson format.
 * @property type_label - Display label for the lesson format.
 * @property status - The lesson publishing state.
 * @property status_label - Display label for the lesson state.
 * @property content - The lesson content, or null when none is set.
 * @property video_url - The lesson video URL, or null when none is set.
 * @property duration_minutes - Lesson duration in minutes, or null when unknown.
 * @property position - Position of the lesson in its section.
 * @property materials_count - Number of materials attached to the lesson.
 * @property assessment - The lesson assessment summary, or null when none exists.
 */
export interface CurriculumLessonView {
    id: number;
    title: string;
    type: LessonType;
    type_label: string;
    status: LessonStatus;
    status_label: string;
    content: string | null;
    video_url: string | null;
    duration_minutes: number | null;
    position: number;
    materials_count: number;
    assessment: {
        id: number;
        title: string;
        source: string;
        pass_percent: number;
        questions_count: number;
    } | null;
}

/**
 * A section in an instructor curriculum.
 *
 * @property id - The section identifier.
 * @property title - The section title.
 * @property description - The section description, or null when none is set.
 * @property position - Position of the section in the course.
 * @property lessons - Lessons in the section.
 */
export interface CurriculumSectionView {
    id: number;
    title: string;
    description: string | null;
    position: number;
    lessons: CurriculumLessonView[];
}

/**
 * A course as shown to a student.
 *
 * @property id - The course identifier.
 * @property title - The course title.
 * @property description - The course description, or null when none is set.
 * @property instructor - The instructor name, or null when not provided.
 * @property sections_count - The number of sections in the course.
 * @property lessons_count - The number of lessons in the course.
 * @property is_private - Whether the course is hidden from the student catalogue.
 * @property is_paid - Whether the course requires payment.
 * @property price_label - Formatted price label, or null for a free course.
 * @property enrolled - Whether the student is enrolled in the course.
 * @property can_access - Whether the student may open the course.
 * @property payment_status - The student payment state, or null when not applicable.
 * @property payment_label - Display label for the payment state, or null.
 * @property progress - Lesson completion counts and percent for the student.
 * @property progress.completed - Number of completed lessons.
 * @property progress.total - Total number of lessons.
 * @property progress.percent - Completion percent.
 * @property can_enroll - Whether the student may enroll now.
 * @property needs_payment - Whether an enrolled student still needs to pay.
 * @property next_lesson_id - The next lesson to continue with, or null.
 */
export interface StudentCourseView {
    id: number;
    title: string;
    description: string | null;
    instructor: string | null;
    sections_count: number;
    lessons_count: number;
    is_private: boolean;
    is_paid: boolean;
    price_label: string | null;
    enrolled: boolean;
    can_access: boolean;
    payment_status: PaymentStatus | null;
    payment_label: string | null;
    progress: { completed: number; total: number; percent: number };
    can_enroll: boolean;
    needs_payment: boolean;
    next_lesson_id: number | null;
}

/**
 * A lesson in a student course outline.
 *
 * @property id - The lesson identifier.
 * @property title - The lesson title.
 * @property type - The lesson format.
 * @property type_label - Display label for the lesson format.
 * @property duration_minutes - Lesson duration in minutes, or null when unknown.
 * @property progress - The student progress state for the lesson.
 * @property completed - Whether the student has completed the lesson.
 * @property unlocked - Whether the student may open the lesson.
 */
export interface StudentLessonRow {
    id: number;
    title: string;
    type: LessonType;
    type_label: string;
    duration_minutes: number | null;
    progress: LessonProgressStatus;
    completed: boolean;
    unlocked: boolean;
}

/**
 * A course section as shown to a student.
 *
 * @property id - The section identifier.
 * @property title - The section title.
 * @property description - The section description, or null when none is set.
 * @property lessons - Lessons in the section.
 */
export interface StudentSectionView {
    id: number;
    title: string;
    description: string | null;
    lessons: StudentLessonRow[];
}

/**
 * A session linked to a course or a lesson.
 *
 * @property id - The session identifier.
 * @property title - The session title.
 * @property description - The session description, or null when none is set.
 * @property lesson - The linked lesson title, or null.
 * @property classroom - The linked classroom name, or null.
 * @property state - The session state.
 * @property starts_at - The session start time, or null when not scheduled.
 * @property ends_at - The session end time, or null when not scheduled.
 * @property classroom_id - The classroom whose call this session belongs to.
 */
export interface StudentCourseSessionView {
    id: number;
    title: string;
    description: string | null;
    lesson: string | null;
    classroom: string | null;
    state: SessionState;
    starts_at: string | null;
    ends_at: string | null;
    classroom_id: number;
}

/**
 * A lesson as shown to a student.
 *
 * @property id - The lesson identifier.
 * @property title - The lesson title.
 * @property type - The lesson format.
 * @property type_label - Display label for the lesson format.
 * @property content - The lesson content, or null when none is set.
 * @property summary - The lesson summary.
 * @property key_terms - Key terms defined in the lesson.
 * @property video_url - The lesson video URL, or null when none is set.
 * @property duration_minutes - Lesson duration in minutes, or null when unknown.
 * @property section - The section title, or null when the lesson has no section.
 * @property course - The course that contains the lesson.
 * @property course.id - The course identifier.
 * @property course.title - The course title.
 * @property materials - Materials attached to the lesson.
 * @property progress - The student progress state for the lesson.
 * @property completed - Whether the student has completed the lesson.
 * @property completed_at - The completion time, or null when not completed.
 */
export interface StudentLessonView {
    id: number;
    title: string;
    type: LessonType;
    type_label: string;
    content: string | null;
    summary: string;
    key_terms: string[];
    video_url: string | null;
    duration_minutes: number | null;
    section: string | null;
    course: {
        id: number;
        title: string;
    };
    materials: CourseMaterialView[];
    progress: LessonProgressStatus;
    completed: boolean;
    completed_at: string | null;
}

/**
 * The lesson before or after a lesson being read.
 *
 * @property id - The lesson identifier.
 * @property title - The lesson title.
 */
export interface LessonNeighbourView {
    id: number;
    title: string;
}

// Lesson assessment types.

/**
 * Assessment status shown on lesson and course pages.
 *
 * @property available - Whether an assessment is available.
 * @property preparing - Whether the assessment is still being prepared by the server.
 * @property passed - Whether the student has passed the assessment.
 * @property attempted - Whether the student has submitted an attempt.
 * @property score - The latest score, or null when there is no scored attempt.
 * @property total - The total score available.
 * @property percent - The latest score as a percent, or null.
 * @property pass_percent - Percent required to pass.
 * @property lesson_id - The lesson the assessment belongs to.
 */
export interface LessonAssessmentSummary {
    available: boolean;
    preparing: boolean;
    passed: boolean;
    attempted: boolean;
    score: number | null;
    total: number;
    percent: number | null;
    pass_percent: number;
    lesson_id: number;
}

/** Format of an assessment question. */
export type AssessmentQuestionType = 'multiple_choice' | 'essay';

/**
 * One assessment question.
 *
 * Correct answer fields are present only after a passing submission.
 *
 * @property id - The question identifier.
 * @property type - The question format.
 * @property prompt - The question text.
 * @property options - Answer options for a multiple choice question.
 * @property concept - The concept tested by the question, or null.
 * @property correct_index - Index of the correct option, when provided.
 * @property explanation - Explanation of the correct answer, when provided.
 * @property model_answer - Model answer for an essay question, when provided.
 * @property key_points - Key points for an essay answer, when provided.
 * @property feedback - Feedback on the student answer, when provided.
 * @property chosen_index - Index of the option chosen by the student, when provided.
 * @property chosen_text - Text answer chosen by the student, when provided.
 * @property correct - Whether the student answer was correct, when graded.
 */
export interface AssessmentQuestionView {
    id: number;
    type: AssessmentQuestionType;
    prompt: string;
    options: string[];
    concept: string | null;
    correct_index?: number;
    explanation?: string | null;
    model_answer?: string | null;
    key_points?: string[] | null;
    feedback?: string | null;
    chosen_index?: number | null;
    chosen_text?: string | null;
    correct?: boolean;
}

/**
 * Data for a lesson assessment page.
 *
 * @property id - The assessment identifier.
 * @property title - The assessment title.
 * @property preparing - Whether the assessment is still being prepared by the server.
 * @property pass_percent - Percent required to pass.
 * @property questions - Questions in the assessment.
 * @property attempt - The latest student attempt, or null when none exists.
 * @property attempt.score - The attempt score.
 * @property attempt.total - The total score available.
 * @property attempt.percent - The attempt score as a percent.
 * @property attempt.passed - Whether the attempt passed.
 * @property attempt.answer_key_visible - Whether correct answers are visible.
 * @property attempt.completed_at - The attempt completion time, or null.
 */
export interface AssessmentView {
    id: number;
    title: string;
    preparing: boolean;
    pass_percent: number;
    questions: AssessmentQuestionView[];
    attempt: {
        score: number;
        total: number;
        percent: number;
        passed: boolean;
        answer_key_visible: boolean;
        completed_at: string | null;
    } | null;
}

/**
 * A tutor answer and the learning context used to produce it.
 *
 * @property answer - The answer text.
 * @property source - Whether the answer came from the AI service or a local source.
 * @property notice - An optional notice shown with the answer, or null.
 * @property context - Learning context used for the answer.
 * @property context.counts - Counts of weak and mastered concepts.
 * @property context.counts.weak - Number of weak concepts.
 * @property context.counts.mastered - Number of mastered concepts.
 * @property context.current - The lesson the student is currently reading, or null.
 * @property context.current.title - The current lesson title.
 * @property context.current.summary - The current lesson summary.
 * @property context.weak - Weak concepts with mastery and lesson information.
 * @property context.mastered - Mastered concepts with mastery and lesson information.
 * @property context.resources - Labels of resources used for the answer.
 */
export interface TutorAnswerView {
    answer: string;
    source: 'ai' | 'local';
    notice: string | null;
    context: {
        counts: { weak: number; mastered: number };
        current: { title: string; summary: string } | null;
        weak: Array<{ concept: string; mastery: number; lesson_id: number | null; status_label: string }>;
        mastered: Array<{ concept: string; mastery: number; lesson_id: number | null; status_label: string }>;
        resources: string[];
    };
}

/**
 * Context reported by a role assistant for an answer.
 *
 * @property resources - Labels of courses, lessons, or snapshots used for the answer.
 * @property courses - Courses used for the answer, when applicable.
 * @property weak - Weak concepts used for the answer, when applicable.
 * @property mastered - Mastered concepts used for the answer, when applicable.
 * @property snapshot - Additional snapshot data for the assistant role, when applicable.
 */
export interface AssistantAnswerContext {
    resources?: string[];
    courses?: Array<{ id: number; title: string }>;
    weak?: Array<{ concept: string; mastery: number }>;
    mastered?: Array<{ concept: string; mastery: number }>;
    snapshot?: Record<string, unknown>;
    [key: string]: unknown;
}

/**
 * One event from a role assistant answer stream.
 *
 * Events are start, delta, notice, and done. Delta events include text.
 * Notice events include message. Done events include source and context.
 */
export type AssistantStreamEvent =
    | { type: 'start' }
    | { type: 'delta'; text: string }
    | { type: 'notice'; message: string }
    | { type: 'done'; source: 'ai' | 'local'; context: AssistantAnswerContext };

/**
 * One event from a tutor answer stream.
 *
 * Events are start, delta, notice, and done. Delta events include text.
 * Notice events include message. Done events include source and context.
 */
export type TutorStreamEvent =
    | { type: 'start' }
    | { type: 'delta'; text: string }
    | { type: 'notice'; message: string }
    | { type: 'done'; source: 'ai' | 'local'; context: TutorAnswerView['context'] };

// Class assignment types.

/**
 * One document attached to an assignment brief or student submission.
 *
 * @property id - The document identifier.
 * @property file_name - The original document file name.
 * @property mime_type - The document MIME type, or null.
 * @property preview_kind - How the browser can preview the file, or null for a download-only file.
 * @property size - The document size in bytes.
 */
export interface AssignmentDocumentView {
    id: number;
    file_name: string;
    mime_type: string | null;
    preview_kind: 'image' | 'pdf' | null;
    size: number;
}

/**
 * A student submission for an assignment.
 *
 * @property id - The submission identifier.
 * @property student - The student name, when provided.
 * @property email - The student email address, when provided.
 * @property body - The submitted text body, or null.
 * @property file_name - The submitted file name, or null.
 * @property mime_type - The submitted file MIME type, or null.
 * @property preview_kind - How the browser can preview the file, or null for a download-only file.
 * @property has_file - Whether a file was submitted.
 * @property assignment_id - The assignment the submission belongs to.
 * @property status - Whether the submission has been graded.
 * @property grade - The grade given to the submission, or null.
 * @property feedback - Feedback on the submission, or null.
 * @property submitted_at - The submission time, or null.
 * @property graded_at - The grading time, or null when not graded.
 */
export interface AssignmentSubmissionView {
    id: number;
    student?: string | null;
    email?: string | null;
    body: string | null;
    file_name: string | null;
    mime_type?: string | null;
    preview_kind?: 'image' | 'pdf' | null;
    has_file: boolean;
    documents?: AssignmentDocumentView[];
    assignment_id: number;
    status: 'submitted' | 'graded';
    grade: number | null;
    feedback: string | null;
    submitted_at: string | null;
    graded_at: string | null;
}

/**
 * An assignment as shown to a student.
 *
 * @property id - The assignment identifier.
 * @property title - The assignment title.
 * @property description - The assignment description, or null when none is set.
 * @property classroom - The classroom name, or null when not linked to a classroom.
 * @property course - The course name, or null when not linked to a course.
 * @property audience - Display label for the class or course this assignment belongs to.
 * @property due_at - The due time, or null when no due time is set.
 * @property overdue - Whether the due time has passed.
 * @property max_points - Maximum points for the assignment.
 * @property submission - The student submission, or null when none exists.
 * @property url - The URL for the assignment.
 */
export interface StudentAssignmentView {
    id: number;
    title: string;
    description: string | null;
    classroom: string | null;
    course: string | null;
    audience?: string;
    due_at: string | null;
    overdue: boolean;
    max_points: number;
    submission: AssignmentSubmissionView | null;
    url: string;
}

/**
 * Detailed assignment information.
 *
 * @property id - The assignment identifier.
 * @property title - The assignment title.
 * @property description - The assignment description, or null when none is set.
 * @property instructions - Assignment instructions, or null when none are set.
 * @property classroom - The classroom name, or null when not linked to a classroom.
 * @property course - The course name, or null when not linked to a course.
 * @property audience - Display label for the class or course this assignment belongs to.
 * @property lesson - The linked lesson title, or null.
 * @property due_at - The due time, or null when no due time is set.
 * @property overdue - Whether the due time has passed.
 * @property max_points - Maximum points for the assignment.
 * @property file_name - Attached file name, or null when no file is attached.
 * @property mime_type - Attached file MIME type, or null when no file is attached.
 * @property preview_kind - How the browser can preview the brief, or null for a download-only file.
 * @property has_file - Whether a brief file is attached.
 */
export interface AssignmentDetailView {
    id: number;
    title: string;
    description: string | null;
    instructions: string | null;
    classroom: string | null;
    course: string | null;
    audience?: string;
    lesson: string | null;
    due_at: string | null;
    overdue: boolean;
    max_points: number;
    file_name: string | null;
    mime_type: string | null;
    preview_kind: 'image' | 'pdf' | null;
    has_file: boolean;
    documents?: AssignmentDocumentView[];
}

/**
 * An assignment as shown to an instructor.
 *
 * @property id - The assignment identifier.
 * @property title - The assignment title.
 * @property classroom - The classroom name, or null when not linked to a classroom.
 * @property course - The course name, or null when not linked to a course.
 * @property audience - Display label for the class or course this assignment belongs to.
 * @property due_at - The due time, or null when no due time is set.
 * @property overdue - Whether the due time has passed.
 * @property max_points - Maximum points for the assignment.
 * @property submissions_count - Number of submissions received.
 * @property graded_count - Number of submissions that have been graded.
 * @property file_name - Attached file name, when provided.
 * @property mime_type - Attached file MIME type, or null.
 * @property preview_kind - How the browser can preview the brief, or null for a download-only file.
 * @property has_file - Whether a brief file is attached.
 */
export interface InstructorAssignmentView {
    id: number;
    title: string;
    classroom: string | null;
    course: string | null;
    audience?: string;
    due_at: string | null;
    overdue: boolean;
    max_points: number;
    submissions_count: number;
    graded_count: number;
    file_name?: string | null;
    mime_type?: string | null;
    preview_kind?: 'image' | 'pdf' | null;
    has_file?: boolean;
}

/**
 * An assignment listed for a class.
 *
 * @property id - The assignment identifier.
 * @property title - The assignment title.
 * @property due_at - The due time, or null when no due time is set.
 * @property overdue - Whether the due time has passed.
 * @property max_points - Maximum points for the assignment.
 * @property submissions_count - Number of submissions received.
 * @property graded_count - Number of submissions that have been graded.
 * @property file_name - Attached file name, or null when no file is attached.
 * @property mime_type - Attached file MIME type, or null.
 * @property preview_kind - How the browser can preview the brief, or null for a download-only file.
 * @property has_file - Whether a brief file is attached.
 */
export interface ClassAssignmentView {
    id: number;
    title: string;
    due_at: string | null;
    overdue: boolean;
    max_points: number;
    submissions_count: number;
    graded_count: number;
    file_name: string | null;
    mime_type?: string | null;
    preview_kind?: 'image' | 'pdf' | null;
    has_file: boolean;
}

/** Payment state of a student for a paid course. */
export type PaymentStatus = 'free' | 'unpaid' | 'pending' | 'paid';

/**
 * Payment state for a class or course.
 *
 * @property required - Whether payment is required.
 * @property enrolled - Whether the student is enrolled.
 * @property can_access - Whether the student may access the class or course.
 * @property status - The payment state.
 * @property status_label - Display label for the payment state.
 * @property price_cents - The price in minor currency units.
 * @property currency - The currency code for the price.
 * @property price_label - Formatted price label, or null when unavailable.
 * @property payment_url - The payment page URL, or null when unavailable.
 * @property payment_instructions - Payment instructions for the student, or null.
 * @property reference - The payment reference, or null when not applicable.
 * @property paid_at - The time payment was confirmed, or null.
 * @property course_id - The course this payment state belongs to, or null for a free class.
 * @property can_checkout - Whether the student may start a card checkout now.
 */
export interface PaymentState {
    required: boolean;
    enrolled: boolean;
    can_access: boolean;
    status: PaymentStatus;
    status_label: string;
    price_cents: number;
    currency: string;
    price_label: string | null;
    payment_url: string | null;
    payment_instructions: string | null;
    reference: string | null;
    paid_at: string | null;
    course_id: number | null;
    can_checkout: boolean;
}

/**
 * State of a class session.
 *
 * live means the instructor has the room open. waiting means a session was
 * announced and has not started. passed means the session is over and cannot
 * be joined. none means no session was announced.
 */
export type SessionState = 'live' | 'waiting' | 'passed' | 'none';

/**
 * A PDF attached to a session for students to download.
 *
 * @property id - The material identifier.
 * @property name - The material name.
 * @property pages - The number of pages in the document.
 * @property size - The document size, in bytes.
 * @property classroom_id - The classroom the document belongs to.
 */
export interface SessionMaterial {
    id: number;
    name: string;
    pages: number;
    size: number;
    classroom_id: number;
}

/**
 * A session of a class.
 *
 * @property id - The session identifier.
 * @property title - Instructor name for the session. May be null or empty.
 * @property description - Description of what the session covers, or null.
 * @property state - The session state.
 * @property starts_at - The session start time, or null when not scheduled.
 * @property ends_at - The session end time, or null when not scheduled.
 * @property when - Formatted session date and time label.
 * @property until - Formatted label for the time until the session.
 * @property materials - Materials to read or print before the session opens.
 */
export interface ClassSession {
    id: number;
    title: string | null;
    description: string | null;
    state: SessionState;
    starts_at: string | null;
    ends_at: string | null;
    when: string;
    until: string;
    materials: SessionMaterial[];
}

/**
 * The next announced session for a class.
 *
 * @property when - Formatted session date and time label.
 * @property until - Formatted label for the time until the session.
 * @property title - Instructor name for the session, or null.
 * @property description - Description of what the session covers, or null.
 * @property state - The session state.
 * @property materials - Materials for the session.
 */
export interface NextSession {
    when: string;
    until: string;
    title: string | null;
    description: string | null;
    state: SessionState;
    materials: SessionMaterial[];
}

/**
 * A PDF in an instructor class library.
 *
 * @property added - Formatted label for when the material was added.
 */
export interface ClassMaterial extends SessionMaterial {
    added: string;
}

/**
 * A classroom as shown on the instructor dashboard.
 *
 * @property live - Whether a room is open in this class now.
 * @property in_call - Number of students in the call now.
 * @property last_session - Formatted label for when the room was last open.
 * @property next_session - The next announced session, when one exists.
 */
export interface TeachingClassroom extends ClassroomSummary {
    live: boolean;
    in_call: number;
    last_session: string;
    next_session?: NextSession | null;
}

/**
 * A course as shown on the instructor dashboard.
 *
 * @property students - Number of students in the classes in this course.
 */
export interface TeachingCourse extends CourseSummary {
    students: number;
}

/**
 * Summary numbers for the instructor dashboard.
 *
 * @property live_classes - Number of classes with a live room.
 * @property in_call - Number of students currently in calls.
 * @property classes - Total number of classes.
 * @property students - Total number of students.
 * @property unassigned - Number of students not assigned to a class.
 * @property rooms_this_week - Number of rooms opened in the last seven days.
 * @property minutes_taught_this_week - Minutes students spent in class in the
 *   last seven days.
 * @property new_students_this_week - Students who joined in the last seven days.
 * @property assignments_to_grade - Submitted assignments waiting to be graded.
 */
export interface TeachingStats {
    live_classes: number;
    in_call: number;
    classes: number;
    students: number;
    unassigned: number;
    rooms_this_week: number;
    minutes_taught_this_week: number;
    new_students_this_week: number;
    assignments_to_grade: number;
}

/**
 * One entry in the instructor activity feed.
 *
 * @property id - The entry identifier.
 * @property kind - The kind of activity.
 * @property title - The entry title.
 * @property meta - Additional short text for the entry.
 * @property at - Formatted time label provided by the server.
 * @property classroom_id - The classroom the entry links to.
 * @property date - The attendance date for call entries, or null for enrolment entries.
 */
export interface ActivityEntry {
    id: string;
    kind: 'call' | 'enrolment';
    title: string;
    meta: string;
    at: string;
    classroom_id: number;
    date: string | null;
}

/**
 * A classroom as shown on the student dashboard.
 *
 * @property instructor - The instructor name, or null when not provided.
 * @property live - Whether a room is open in this class now.
 * @property last_attended - Formatted label for the last attended session.
 * @property next_session - The next session this student may enter, when one
 *   was announced.
 * @property payment - Payment state for the class for this student.
 */
export interface StudentClassroom extends ClassroomSummary {
    instructor: string | null;
    live: boolean;
    last_attended: string;
    next_session?: NextSession | null;
    payment: PaymentState;
}

/**
 * A course the student is enrolled in.
 *
 * @property id - The course identifier.
 * @property title - The course title.
 * @property classes - Number of classes derived from the course enrollment.
 * @property members - Number of members in the course.
 * @property live - Whether a class in the course is live now.
 */
export interface EnrolledCourse {
    id: number;
    title: string;
    classes: number;
    members: number;
    live: boolean;
}

/**
 * A past call session attended by the student.
 *
 * @property id - The session identifier.
 * @property classroom - The classroom name.
 * @property classroom_id - The classroom identifier.
 * @property when - Formatted session date and time label.
 * @property duration - Formatted session duration label.
 * @property live - Whether the session is still live.

 */
export interface StudySession {
    id: number;
    classroom: string;
    classroom_id: number;
    when: string;
    duration: string;
    live: boolean;
}

/**
 * Summary numbers for the student dashboard.
 *
 * @property classes - Total number of classes.
 * @property courses - Total number of courses.
 * @property live - Number of live classes.
 * @property in_call - Number of calls the student is currently in.
 * @property time_in_class - Formatted total time spent in class.
 * @property sessions - Total number of past sessions.
 */
export interface StudyStats {
    classes: number;
    courses: number;
    live: number;
    in_call: number;
    time_in_class: string;
    sessions: number;
}

/**
 * One course in the learning overview.
 *
 * @property id - The course identifier.
 * @property title - The course title.
 * @property completed - Number of completed lessons.
 * @property total - Total number of lessons.
 * @property percent - Completion percent.
 * @property next_lesson_id - The next lesson to open, or null when none exists.
 */
export interface LearningCourseView {
    id: number;
    title: string;
    completed: number;
    total: number;
    percent: number;
    next_lesson_id: number | null;
}

/**
 * The next action suggested in a course.
 *
 * @property id - The task identifier.
 * @property kind - The kind of action.
 * @property label - The task label.
 * @property context - Short context text for the task.
 * @property course_id - The course the task links to, when it has one.
 * @property lesson_id - The lesson the task links to, when it has one.
 * @property assignment_id - The assignment the task links to, when it has one.
 * @property classroom_id - The classroom the task links to, when it has one.
 */
export interface LearningTask {
    id: number;
    kind: 'lesson' | 'course' | 'call' | 'payment' | 'assignment';
    label: string;
    context: string;
    course_id?: number;
    lesson_id?: number;
    assignment_id?: number;
    classroom_id?: number;
}

/**
 * Learning progress and next actions for a dashboard.
 *
 * @property courses - Courses in the learning overview.
 * @property tasks - Suggested next actions.
 * @property stats - Summary learning numbers.
 * @property stats.courses - Number of courses.
 * @property stats.completed - Number of completed lessons.
 * @property stats.lessons - Total number of lessons.
 * @property stats.percent - Overall completion percent.
 */
export interface LearningView {
    courses: Paginated<LearningCourseView>;
    tasks: LearningTask[];
    stats: { courses: number; courses_completed: number; completed: number; lessons: number; percent: number };
}

/**
 * One card payment on the instructor payout page.
 *
 * @property id - The transaction identifier.
 * @property reference - The payment reference, or null when not provided.
 * @property status - The transaction status code.
 * @property status_label - Display label for the transaction status.
 * @property amount_cents - The transaction amount in minor currency units.
 * @property fee_cents - The transaction fee in minor currency units.
 * @property net_cents - The net amount in minor currency units.
 * @property currency - The currency code for the amounts.
 * @property student - The student name.
 * @property course - The course title, or null when not linked to a course.
 * @property created_at - The transaction time.
 */
export interface PaymentTransactionRow {
    id: number;
    reference: string | null;
    status: string;
    status_label: string;
    amount_cents: number;
    fee_cents: number;
    net_cents: number;
    currency: string;
    student: string;
    course: string | null;
    created_at: string;
}

/**
 * A payout made by Stripe to an instructor connected account.
 *
 * @property id - The payout identifier.
 * @property amount_cents - The payout amount in minor currency units.
 * @property currency - The currency code for the amount.
 * @property status - The payout status code.
 * @property status_label - Display label for the payout status.
 * @property reference - The payout reference.
 * @property created_at - The time the payout was created.
 * @property paid_at - The time the payout was paid, or null when not paid.
 */
export interface PayoutRow {
    id: number;
    amount_cents: number;
    currency: string;
    status: string;
    status_label: string;
    reference: string;
    created_at: string;
    paid_at: string | null;
}

declare module '@inertiajs/react' {
    interface PageProps extends SharedProps {}
}
