import { Form } from '@inertiajs/react';
import { OptionText } from '@/components/exams/option-text';
import { SiteMeta } from '@/components/academy/site/site-meta';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { submit } from '@/routes/placement';

type Question = {
    id: string;
    type: 'single' | 'multiple' | 'true_false' | 'short';
    body: string;
    options: { id: string; text: string }[];
};

type Props = {
    test: { code: string; title: string; instructions: string | null };
    questions: Question[];
};

/** The public placement test: answer everything, then see the result. */
export default function Placement({ test, questions }: Props) {
    const { t } = useTrans();

    return (
        <>
            <SiteMeta title={test.title} description={test.instructions} />
            <section className="border-b bg-card">
                <div className="site-container grid gap-2 py-8 md:py-10">
                    <p className="text-sm text-muted-foreground">
                        {t('Placement test')}
                    </p>
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {test.title}
                    </h1>
                    {test.instructions && (
                        <p className="max-w-2xl whitespace-pre-line text-muted-foreground">
                            {test.instructions}
                        </p>
                    )}
                    <p className="text-sm text-muted-foreground">
                        {t(':count questions. No account needed.', {
                            count: String(questions.length),
                        })}
                    </p>
                </div>
            </section>
            <div className="site-container py-8">
                <Form
                    action={submit.url(test.code)}
                    method="post"
                    className="mx-auto grid max-w-3xl gap-4"
                    transform={(data) => {
                        const answers: Record<string, string | string[]> = {};
                        for (const q of questions) {
                            const v = data[`q_${q.id}`];
                            if (v === undefined || v === '') {
                                continue;
                            }
                            answers[q.id] =
                                q.type === 'multiple'
                                    ? ([] as string[]).concat(
                                          v as string | string[],
                                      )
                                    : q.type === 'short'
                                      ? String(v)
                                      : [String(v)];
                        }

                        return { answers };
                    }}
                >
                    {({ processing }) => (
                        <>
                            {questions.map((q, i) => (
                                <Card key={q.id} data-test="placement-question">
                                    <CardContent className="grid gap-3 pt-6">
                                        <p className="font-medium whitespace-pre-line">
                                            <span className="text-muted-foreground">
                                                {i + 1}.{' '}
                                            </span>
                                            {q.body}
                                        </p>
                                        {q.type === 'short' ? (
                                            <Input
                                                name={`q_${q.id}`}
                                                maxLength={500}
                                                aria-label={t('Your answer')}
                                                placeholder={t('Your answer')}
                                            />
                                        ) : (
                                            <div className="grid gap-2">
                                                {q.options.map((o) => (
                                                    <label
                                                        key={o.id}
                                                        className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm has-[:checked]:border-brand has-[:checked]:bg-brand/5"
                                                    >
                                                        <input
                                                            type={
                                                                q.type ===
                                                                'multiple'
                                                                    ? 'checkbox'
                                                                    : 'radio'
                                                            }
                                                            name={
                                                                q.type ===
                                                                'multiple'
                                                                    ? `q_${q.id}[]`
                                                                    : `q_${q.id}`
                                                            }
                                                            value={o.id}
                                                            className="mt-0.5 size-4"
                                                        />
                                                        <span>
                                                            <OptionText
                                                                type={q.type}
                                                                text={o.text}
                                                            />
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            ))}
                            <div>
                                <Button
                                    size="lg"
                                    disabled={processing}
                                    data-test="placement-submit"
                                >
                                    {t('See my result')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
