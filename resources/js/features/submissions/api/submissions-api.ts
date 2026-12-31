import { destroy as destroyAnswer } from '@/routes/answers';
import {
    create as createQuestion,
    show as showQuestion,
} from '@/routes/questions';
import { index as submissionsIndex } from '@/routes/submissions';

export const submissionsRoutes = {
    index: submissionsIndex,
    createQuestion,
    showQuestion,
    destroyAnswerForm: destroyAnswer.form,
} as const;
