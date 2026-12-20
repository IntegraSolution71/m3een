import { Form, usePage } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { SectionHeading } from '@/components/ui/section-heading';
import { StatusNote } from '@/components/people/status-note';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { send } from '@/routes/site/contact';

export const HELP_CATEGORIES = {
    enrollment: 'Courses and enrollment',
    payment: 'Payments',
    technical: 'Technical problem',
    other: 'Something else',
} as const;

/**
 * The academy's contact form. A message opens a help request that the
 * academy's staff answer; the sender gets a private link by e-mail.
 */
export function AcademyContactForm() {
    const { t } = useTrans();
    const { auth } = usePage().props;

    return (
        <section
            data-block="contact-form"
            className="site-container site-section"
        >
            <SectionHeading as="h2" title={t('Send us a message')} />
            <Form
                action={send.url()}
                method="post"
                className="grid max-w-2xl gap-4"
                resetOnSuccess={['subject', 'body']}
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="contact-name"
                                label={t('Your name')}
                                error={errors.name}
                            >
                                <Input
                                    id="contact-name"
                                    name="name"
                                    required
                                    maxLength={120}
                                    autoComplete="name"
                                    defaultValue={auth.user?.name ?? ''}
                                />
                            </Field>
                            <Field
                                id="contact-email"
                                label={t('Email')}
                                error={errors.email}
                            >
                                <Input
                                    id="contact-email"
                                    name="email"
                                    type="email"
                                    required
                                    dir="ltr"
                                    maxLength={254}
                                    autoComplete="email"
                                    defaultValue={auth.user?.email ?? ''}
                                />
                            </Field>
                            <Field
                                id="contact-phone"
                                label={t('Phone (optional)')}
                                error={errors.phone}
                            >
                                <Input
                                    id="contact-phone"
                                    name="phone"
                                    type="tel"
                                    dir="ltr"
                                    maxLength={40}
                                    autoComplete="tel"
                                />
                            </Field>
                            <Field
                                id="contact-category"
                                label={t('Topic')}
                                error={errors.category}
                            >
                                <select
                                    id="contact-category"
                                    name="category"
                                    defaultValue="enrollment"
                                    className={selectClass}
                                >
                                    {Object.entries(HELP_CATEGORIES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {t(label)}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </Field>
                        </div>
                        <Field
                            id="contact-subject"
                            label={t('Subject')}
                            error={errors.subject}
                        >
                            <Input
                                id="contact-subject"
                                name="subject"
                                required
                                minLength={3}
                                maxLength={200}
                            />
                        </Field>
                        <Field
                            id="contact-body"
                            label={t('Message')}
                            error={errors.body}
                        >
                            <textarea
                                id="contact-body"
                                name="body"
                                required
                                minLength={10}
                                maxLength={5000}
                                rows={6}
                                className={textareaClass}
                            />
                        </Field>
                        {/* Left empty by people; bots fill it. */}
                        <div aria-hidden="true" className="hidden">
                            <label>
                                Website
                                <input
                                    type="text"
                                    name="website"
                                    tabIndex={-1}
                                    autoComplete="off"
                                />
                            </label>
                        </div>
                        <StatusNote
                            messages={{
                                'help-request-sent':
                                    'Thank you. Your message was sent and we will reply by e-mail.',
                            }}
                        />
                        <div>
                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="contact-send"
                            >
                                <Send className="size-4" aria-hidden="true" />
                                {t('Send message')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}
