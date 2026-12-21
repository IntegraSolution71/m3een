export type QuestionType =
    | 'single'
    | 'multiple'
    | 'true_false'
    | 'short'
    | 'essay'
    | 'file';

export type AssessmentType = 'quiz' | 'exam' | 'assignment' | 'placement';

export type BankQuestion = {
    id: string;
    type: QuestionType;
    body: string;
    explanation: string | null;
    topic: string | null;
    points: number;
    accepted_answers: string[];
    options: { id: string; text: string; is_correct: boolean }[];
    answered?: boolean;
    removed?: boolean;
};

export type AttemptSummary = {
    id: string;
    number: number;
    status: 'in_progress' | 'submitted' | 'graded';
    started_at: string;
    deadline_at: string | null;
    submitted_at: string | null;
    auto_submitted: boolean;
    score: number | null;
    max_score: number;
    percent: number | null;
    passed: boolean | null;
};

export type AttemptQuestion = {
    id: string;
    answer_id: string;
    type: QuestionType;
    body: string;
    points: number;
    options: { id: string; text: string; is_correct?: boolean }[];
    answer: {
        option_ids: string[];
        text: string | null;
        file: { name: string; size_bytes: number; url: string } | null;
    };
    auto_score?: number | null;
    manual_score?: number | null;
    score?: number | null;
    feedback?: string | null;
    explanation?: string | null;
    accepted_answers?: string[];
};

export const attemptTone: Record<AttemptSummary['status'], string> = {
    in_progress:
        'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200',
    submitted:
        'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    graded: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200',
};
