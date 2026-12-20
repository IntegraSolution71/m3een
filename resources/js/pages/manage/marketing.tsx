import { Form, Head, router } from '@inertiajs/react';
import { Copy, Pause, Play, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import { Cell, Flash, Section, Table, When } from '@/components/admin/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/marketing';
import * as couponRoutes from '@/routes/manage/marketing/coupons';
import * as linkRoutes from '@/routes/manage/marketing/links';
import * as trackingRoutes from '@/routes/manage/marketing/tracking';
import * as announcementRoutes from '@/routes/manage/marketing/announcement';
import { fromLocalInput, toLocalInput } from '@/lib/datetime';

type Item = { id: string; title: string; currency: string };

type Coupon = {
    id: string;
    code: string;
    description: string | null;
    kind: 'percent' | 'fixed';
    value: number;
    currency: string | null;
    applies_to: 'all' | 'course' | 'bundle';
    course_id: string | null;
    bundle_id: string | null;
    max_uses: number | null;
    uses: number;
    redeemed: number;
    starts_at: string | null;
    ends_at: string | null;
    is_active: boolean;
    current: boolean;
};

type Link = {
    id: string;
    slug: string;
    name: string;
    target: 'home' | 'course' | 'bundle';
    course_id: string | null;
    bundle_id: string | null;
    utm_source: string | null;
    utm_medium: string | null;
    utm_campaign: string | null;
    clicks: number;
    is_active: boolean;
    url: string;
};

type Props = {
    enabled: boolean;
    coupons: Coupon[];
    links: Link[];
    courses: Item[];
    bundles: Item[];
    trackingIds: {
        ga_measurement_id: string | null;
        meta_pixel_id: string | null;
    };
    announcement: {
        text: string | null;
        url: string | null;
        until: string | null;
    };
};

const flash = {
    'coupon-created': 'The coupon was created.',
    'coupon-updated': 'The coupon was updated.',
    'coupon-paused':
        'The coupon has been used, so it was paused instead of deleted.',
    'coupon-deleted': 'The coupon was deleted.',
    'link-created': 'The link was created.',
    'link-updated': 'The link was updated.',
    'link-deleted': 'The link was deleted.',
    'tracking-saved': 'Tracking settings saved.',
    'announcement-saved': 'The announcement bar is on your site.',
    'announcement-removed': 'The announcement bar was removed.',
};

/** Coupons, tracking links and the academy's own analytics ids. */
export default function Marketing({
    enabled,
    coupons,
    links,
    courses,
    bundles,
    trackingIds,
    announcement,
}: Props) {
    const { t, locale } = useTrans();
    const [kind, setKind] = useState<'percent' | 'fixed'>('percent');
    const [appliesTo, setAppliesTo] = useState<'all' | 'course' | 'bundle'>(
        'all',
    );
    const [target, setTarget] = useState<'home' | 'course' | 'bundle'>('home');
    const [copied, copy] = useClipboard();
    const opts = { preserveScroll: true };
    const itemName = (c: {
        course_id: string | null;
        bundle_id: string | null;
    }) =>
        c.course_id
            ? (courses.find((x) => x.id === c.course_id)?.title ?? '—')
            : c.bundle_id
              ? (bundles.find((x) => x.id === c.bundle_id)?.title ?? '—')
              : t('Everything');

    return (
        <>
            <Head title={t('Marketing')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Marketing')}</h1>
                <Flash messages={flash} />
                {!enabled && (
                    <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        {t(
                            'Marketing tools are not in your plan. You can pause or remove what exists; upgrade to add more.',
                        )}
                    </p>
                )}

                <Section
                    title={t('Coupons')}
                    description={t(
                        'A coupon lowers the price at checkout. Each student can use a coupon once. A coupon that covers the whole price enrolls the student without payment.',
                    )}
                >
                    <Table
                        headers={[
                            'Code',
                            'Discount',
                            'For',
                            'Uses',
                            'Ends',
                            'Status',
                            '',
                        ]}
                        empty={coupons.length === 0}
                    >
                        {coupons.map((c) => (
                            <tr key={c.id} className="border-t">
                                <Cell ltr>
                                    <span className="font-mono">{c.code}</span>
                                </Cell>
                                <Cell ltr>
                                    {c.kind === 'percent'
                                        ? `${c.value}%`
                                        : formatPrice(
                                              c.value,
                                              c.currency ?? 'EGP',
                                              locale,
                                          )}
                                </Cell>
                                <Cell>{itemName(c)}</Cell>
                                <Cell>
                                    {c.uses}
                                    {c.max_uses !== null && ` / ${c.max_uses}`}
                                </Cell>
                                <Cell>
                                    <When at={c.ends_at} />
                                </Cell>
                                <Cell>
                                    <Badge
                                        variant={
                                            c.current ? 'default' : 'outline'
                                        }
                                    >
                                        {c.current
                                            ? t('Active')
                                            : c.is_active
                                              ? t('Not current')
                                              : t('Paused')}
                                    </Badge>
                                </Cell>
                                <Cell end>
                                    <div className="flex justify-end gap-1">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={
                                                c.is_active
                                                    ? t('Pause')
                                                    : t('Resume')
                                            }
                                            onClick={() =>
                                                router.put(
                                                    couponRoutes.active.url(
                                                        c.id,
                                                    ),
                                                    { is_active: !c.is_active },
                                                    opts,
                                                )
                                            }
                                        >
                                            {c.is_active ? (
                                                <Pause className="size-4" />
                                            ) : (
                                                <Play className="size-4" />
                                            )}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Delete')}
                                            onClick={() =>
                                                router.delete(
                                                    couponRoutes.destroy.url(
                                                        c.id,
                                                    ),
                                                    opts,
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </Cell>
                            </tr>
                        ))}
                    </Table>

                    {enabled && (
                        <Form
                            {...couponRoutes.store.form()}
                            options={opts}
                            resetOnSuccess
                            className="mt-4 grid gap-3 border-t pt-4 md:grid-cols-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="code"
                                        label={t('Code')}
                                        error={errors.code}
                                    >
                                        <Input
                                            id="code"
                                            name="code"
                                            dir="ltr"
                                            required
                                            maxLength={32}
                                            className="uppercase"
                                        />
                                    </Field>
                                    <Field
                                        id="kind"
                                        label={t('Discount type')}
                                        error={errors.kind}
                                    >
                                        <select
                                            id="kind"
                                            name="kind"
                                            className={selectClass}
                                            value={kind}
                                            onChange={(e) =>
                                                setKind(
                                                    e.target.value as
                                                        | 'percent'
                                                        | 'fixed',
                                                )
                                            }
                                        >
                                            <option value="percent">
                                                {t('Percent')}
                                            </option>
                                            <option value="fixed">
                                                {t('Fixed amount')}
                                            </option>
                                        </select>
                                    </Field>
                                    <Field
                                        id="value"
                                        label={
                                            kind === 'percent'
                                                ? t('Percent off')
                                                : t('Amount off')
                                        }
                                        error={errors.value}
                                    >
                                        <Input
                                            id="value"
                                            name="value"
                                            type="number"
                                            min={kind === 'percent' ? 1 : 0.01}
                                            step={kind === 'percent' ? 1 : 0.01}
                                            max={
                                                kind === 'percent'
                                                    ? 100
                                                    : undefined
                                            }
                                            required
                                            dir="ltr"
                                        />
                                    </Field>
                                    {kind === 'fixed' && (
                                        <Field
                                            id="currency"
                                            label={t('Currency')}
                                            error={errors.currency}
                                        >
                                            <Input
                                                id="currency"
                                                name="currency"
                                                dir="ltr"
                                                defaultValue="EGP"
                                                maxLength={3}
                                                required
                                            />
                                        </Field>
                                    )}
                                    <Field
                                        id="applies_to"
                                        label={t('For')}
                                        error={errors.applies_to}
                                    >
                                        <select
                                            id="applies_to"
                                            name="applies_to"
                                            className={selectClass}
                                            value={appliesTo}
                                            onChange={(e) =>
                                                setAppliesTo(
                                                    e.target.value as
                                                        | 'all'
                                                        | 'course'
                                                        | 'bundle',
                                                )
                                            }
                                        >
                                            <option value="all">
                                                {t('Everything')}
                                            </option>
                                            <option value="course">
                                                {t('One course')}
                                            </option>
                                            <option value="bundle">
                                                {t('One bundle')}
                                            </option>
                                        </select>
                                    </Field>
                                    {appliesTo === 'course' && (
                                        <Field
                                            id="course_id"
                                            label={t('Course')}
                                            error={errors.course_id}
                                        >
                                            <select
                                                id="course_id"
                                                name="course_id"
                                                className={selectClass}
                                                required
                                            >
                                                {courses.map((c) => (
                                                    <option
                                                        key={c.id}
                                                        value={c.id}
                                                    >
                                                        {c.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    )}
                                    {appliesTo === 'bundle' && (
                                        <Field
                                            id="bundle_id"
                                            label={t('Bundle')}
                                            error={errors.bundle_id}
                                        >
                                            <select
                                                id="bundle_id"
                                                name="bundle_id"
                                                className={selectClass}
                                                required
                                            >
                                                {bundles.map((b) => (
                                                    <option
                                                        key={b.id}
                                                        value={b.id}
                                                    >
                                                        {b.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    )}
                                    <Field
                                        id="max_uses"
                                        label={t('Most uses (optional)')}
                                        error={errors.max_uses}
                                    >
                                        <Input
                                            id="max_uses"
                                            name="max_uses"
                                            type="number"
                                            min={1}
                                            dir="ltr"
                                        />
                                    </Field>
                                    <Field
                                        id="starts_at"
                                        label={t('Starts (optional)')}
                                        error={errors.starts_at}
                                    >
                                        <Input
                                            id="starts_at"
                                            name="starts_at"
                                            type="datetime-local"
                                        />
                                    </Field>
                                    <Field
                                        id="ends_at"
                                        label={t('Ends (optional)')}
                                        error={errors.ends_at}
                                    >
                                        <Input
                                            id="ends_at"
                                            name="ends_at"
                                            type="datetime-local"
                                        />
                                    </Field>
                                    <Field
                                        id="description"
                                        label={t('Note (optional)')}
                                        error={errors.description}
                                    >
                                        <Input
                                            id="description"
                                            name="description"
                                            maxLength={200}
                                        />
                                    </Field>
                                    <div className="flex items-end md:col-span-3">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Add coupon')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </Section>

                <Section
                    title={t('Tracking links')}
                    description={t(
                        'Share a link in an ad or a post. M3een counts its clicks, adds the UTM values for your analytics tool, and remembers it for 30 days, so you can see which link brought each order.',
                    )}
                >
                    <Table
                        headers={['Name', 'Link', 'Goes to', 'Clicks', '']}
                        empty={links.length === 0}
                    >
                        {links.map((l) => (
                            <tr key={l.id} className="border-t">
                                <Cell>
                                    {l.name}
                                    {!l.is_active && (
                                        <Badge
                                            variant="outline"
                                            className="ms-2"
                                        >
                                            {t('Paused')}
                                        </Badge>
                                    )}
                                </Cell>
                                <Cell ltr>
                                    <button
                                        type="button"
                                        className="inline-flex items-center gap-1 font-mono text-xs hover:underline"
                                        onClick={() => copy(l.url)}
                                        aria-label={t('Copy link')}
                                    >
                                        <Copy className="size-3" />
                                        {copied === l.url ? t('Copied') : l.url}
                                    </button>
                                </Cell>
                                <Cell>
                                    {l.target === 'home'
                                        ? t('Home page')
                                        : itemName(l)}
                                </Cell>
                                <Cell>{l.clicks}</Cell>
                                <Cell end>
                                    <div className="flex justify-end gap-1">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={
                                                l.is_active
                                                    ? t('Pause')
                                                    : t('Resume')
                                            }
                                            onClick={() =>
                                                router.put(
                                                    linkRoutes.active.url(l.id),
                                                    { is_active: !l.is_active },
                                                    opts,
                                                )
                                            }
                                        >
                                            {l.is_active ? (
                                                <Pause className="size-4" />
                                            ) : (
                                                <Play className="size-4" />
                                            )}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Delete')}
                                            onClick={() =>
                                                router.delete(
                                                    linkRoutes.destroy.url(
                                                        l.id,
                                                    ),
                                                    opts,
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </Cell>
                            </tr>
                        ))}
                    </Table>

                    {enabled && (
                        <Form
                            {...linkRoutes.store.form()}
                            options={opts}
                            resetOnSuccess
                            className="mt-4 grid gap-3 border-t pt-4 md:grid-cols-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="name"
                                        label={t('Name')}
                                        error={errors.name}
                                    >
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            maxLength={120}
                                        />
                                    </Field>
                                    <Field
                                        id="slug"
                                        label={t('Short name in the link')}
                                        error={errors.slug}
                                        hint={t(
                                            'Small English letters, numbers and dashes, such as summer-ads.',
                                        )}
                                    >
                                        <Input
                                            id="slug"
                                            name="slug"
                                            dir="ltr"
                                            required
                                            maxLength={40}
                                        />
                                    </Field>
                                    <Field
                                        id="target"
                                        label={t('Goes to')}
                                        error={errors.target}
                                    >
                                        <select
                                            id="target"
                                            name="target"
                                            className={selectClass}
                                            value={target}
                                            onChange={(e) =>
                                                setTarget(
                                                    e.target.value as
                                                        | 'home'
                                                        | 'course'
                                                        | 'bundle',
                                                )
                                            }
                                        >
                                            <option value="home">
                                                {t('Home page')}
                                            </option>
                                            <option value="course">
                                                {t('One course')}
                                            </option>
                                            <option value="bundle">
                                                {t('One bundle')}
                                            </option>
                                        </select>
                                    </Field>
                                    {target === 'course' && (
                                        <Field
                                            id="link_course"
                                            label={t('Course')}
                                            error={errors.course_id}
                                        >
                                            <select
                                                id="link_course"
                                                name="course_id"
                                                className={selectClass}
                                                required
                                            >
                                                {courses.map((c) => (
                                                    <option
                                                        key={c.id}
                                                        value={c.id}
                                                    >
                                                        {c.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    )}
                                    {target === 'bundle' && (
                                        <Field
                                            id="link_bundle"
                                            label={t('Bundle')}
                                            error={errors.bundle_id}
                                        >
                                            <select
                                                id="link_bundle"
                                                name="bundle_id"
                                                className={selectClass}
                                                required
                                            >
                                                {bundles.map((b) => (
                                                    <option
                                                        key={b.id}
                                                        value={b.id}
                                                    >
                                                        {b.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    )}
                                    <Field
                                        id="utm_source"
                                        label="utm_source"
                                        error={errors.utm_source}
                                    >
                                        <Input
                                            id="utm_source"
                                            name="utm_source"
                                            dir="ltr"
                                            placeholder="facebook"
                                        />
                                    </Field>
                                    <Field
                                        id="utm_medium"
                                        label="utm_medium"
                                        error={errors.utm_medium}
                                    >
                                        <Input
                                            id="utm_medium"
                                            name="utm_medium"
                                            dir="ltr"
                                            placeholder="cpc"
                                        />
                                    </Field>
                                    <Field
                                        id="utm_campaign"
                                        label="utm_campaign"
                                        error={errors.utm_campaign}
                                    >
                                        <Input
                                            id="utm_campaign"
                                            name="utm_campaign"
                                            dir="ltr"
                                            placeholder="summer"
                                        />
                                    </Field>
                                    <div className="flex items-end md:col-span-3">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Add link')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </Section>

                <Section
                    title={t('Announcement bar')}
                    description={t(
                        'One line along the top of every public page of your site, for an offer or news. Leave the text empty to remove it. Included in every plan.',
                    )}
                >
                    <Form
                        {...announcementRoutes.update.form()}
                        options={opts}
                        transform={(data) => ({
                            ...data,
                            until: fromLocalInput(data.until),
                        })}
                        className="grid max-w-xl gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="announcement_text"
                                    label={t('Text')}
                                    error={errors.text}
                                >
                                    <Input
                                        id="announcement_text"
                                        name="text"
                                        maxLength={200}
                                        defaultValue={announcement.text ?? ''}
                                    />
                                </Field>
                                <Field
                                    id="announcement_url"
                                    label={t('Link (optional)')}
                                    hint={t(
                                        'A page of your site such as /courses, or a full https:// address.',
                                    )}
                                    error={errors.url}
                                >
                                    <Input
                                        id="announcement_url"
                                        name="url"
                                        dir="ltr"
                                        maxLength={500}
                                        defaultValue={announcement.url ?? ''}
                                    />
                                </Field>
                                <Field
                                    id="announcement_until"
                                    label={t('Ends (optional)')}
                                    error={errors.until}
                                >
                                    <Input
                                        id="announcement_until"
                                        name="until"
                                        type="datetime-local"
                                        defaultValue={toLocalInput(
                                            announcement.until,
                                        )}
                                    />
                                </Field>
                                <div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="announcement-save"
                                    >
                                        {t('Save')}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </Section>

                <Section
                    title={t('Your analytics tools')}
                    description={t(
                        'Add your own Google Analytics and Meta Pixel ids. They load on your public pages only (home, courses, bundles, teachers, about, contact), never on lessons, exams or management pages.',
                    )}
                >
                    <Form
                        {...trackingRoutes.update.form()}
                        options={opts}
                        className="grid max-w-xl gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="ga_measurement_id"
                                    label={t('Google Analytics measurement id')}
                                    error={errors.ga_measurement_id}
                                    hint="G-XXXXXXXXXX"
                                >
                                    <Input
                                        id="ga_measurement_id"
                                        name="ga_measurement_id"
                                        dir="ltr"
                                        defaultValue={
                                            trackingIds.ga_measurement_id ?? ''
                                        }
                                    />
                                </Field>
                                <Field
                                    id="meta_pixel_id"
                                    label={t('Meta Pixel id')}
                                    error={errors.meta_pixel_id}
                                >
                                    <Input
                                        id="meta_pixel_id"
                                        name="meta_pixel_id"
                                        dir="ltr"
                                        inputMode="numeric"
                                        defaultValue={
                                            trackingIds.meta_pixel_id ?? ''
                                        }
                                    />
                                </Field>
                                <div>
                                    <Button type="submit" disabled={processing}>
                                        {t('Save')}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </Section>
            </div>
        </>
    );
}

Marketing.layout = {
    breadcrumbs: [{ title: 'Marketing', href: index() }],
};
