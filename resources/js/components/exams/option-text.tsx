import { useTrans } from '@/lib/i18n';
import type { QuestionType } from './types';

/** An option's text; true/false options are stored as keys and translated. */
export function OptionText({
    type,
    text,
}: {
    type: QuestionType;
    text: string;
}) {
    const { t } = useTrans();

    return <>{type === 'true_false' ? t(`exam.tf.${text}`) : text}</>;
}
