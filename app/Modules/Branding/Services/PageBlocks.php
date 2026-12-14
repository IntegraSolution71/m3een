<?php

namespace App\Modules\Branding\Services;

use Illuminate\Validation\Rule;

/**
 * The sections an academy page is built from, and the rules for each.
 *
 * Content sections hold text the academy types. Data sections (categories,
 * courses, teachers, stats, contact) hold only settings, such as how many
 * courses to show or which teachers; their content is read from the
 * academy's own records when the page is shown (SiteSections), so nothing
 * copied into a page can go stale or point at another academy.
 *
 * Text is always rendered as text: no HTML from the editor reaches a page.
 */
class PageBlocks
{
    /** Every section type, in the order the editor offers them. */
    public const array TYPES = [
        'hero', 'categories', 'courses', 'teachers', 'features', 'steps', 'stats',
        'promo', 'testimonials', 'faq', 'cta', 'text', 'contact',
    ];

    /** Sections whose content comes from the academy's records. */
    public const array DATA_TYPES = ['categories', 'courses', 'teachers', 'stats', 'contact'];

    public const array STATS = ['courses', 'lessons', 'students', 'teachers'];

    public const int MAX_BLOCKS = 20;

    /** The fields each section keeps; anything else sent is dropped. */
    private const array FIELDS = [
        'hero' => ['eyebrow', 'heading', 'body', 'cta_label', 'cta_href', 'cta2_label', 'cta2_href'],
        'text' => ['heading', 'body'],
        'features' => ['heading', 'body', 'items'],
        'cta' => ['heading', 'body', 'cta_label', 'cta_href'],
        'categories' => ['heading', 'body', 'limit'],
        'courses' => ['heading', 'body', 'source', 'course_ids', 'category', 'limit'],
        'teachers' => ['heading', 'body', 'teacher_ids', 'limit'],
        'steps' => ['heading', 'body', 'items'],
        'stats' => ['heading', 'show'],
        'promo' => ['placement', 'heading', 'body', 'cta_label', 'cta_href', 'starts_on', 'ends_on'],
        'testimonials' => ['heading', 'body', 'testimonials'],
        'faq' => ['heading', 'body', 'faqs'],
        'contact' => ['heading', 'body'],
    ];

    /** A path on the academy's own site or an https link; never javascript: or //host. */
    private const string LINK = '#^(/(?!/)[^\s]*|https://[^\s]+)$#';

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $link = ['nullable', 'string', 'max:255', 'regex:'.self::LINK];

        return [
            'blocks' => ['present', 'array', 'max:'.self::MAX_BLOCKS],
            'blocks.*.type' => ['required', Rule::in(self::TYPES)],
            'blocks.*.hidden' => ['sometimes', 'boolean'],
            'blocks.*.eyebrow' => ['nullable', 'string', 'max:80'],
            'blocks.*.heading' => ['nullable', 'string', 'max:160'],
            'blocks.*.body' => ['nullable', 'string', 'max:5000'],
            'blocks.*.cta_label' => ['nullable', 'string', 'max:60'],
            'blocks.*.cta_href' => $link,
            'blocks.*.cta2_label' => ['nullable', 'string', 'max:60'],
            'blocks.*.cta2_href' => $link,
            'blocks.*.items' => ['nullable', 'array', 'max:12'],
            'blocks.*.items.*' => ['nullable', 'string', 'max:160'],
            'blocks.*.limit' => ['nullable', 'integer', 'min:1', 'max:12'],
            'blocks.*.source' => ['nullable', Rule::in(['latest', 'selected', 'category'])],
            'blocks.*.course_ids' => ['nullable', 'array', 'max:12'],
            'blocks.*.course_ids.*' => ['uuid'],
            'blocks.*.category' => ['nullable', 'string', 'max:80'],
            'blocks.*.teacher_ids' => ['nullable', 'array', 'max:12'],
            'blocks.*.teacher_ids.*' => ['uuid'],
            'blocks.*.show' => ['nullable', 'array', 'max:4'],
            'blocks.*.show.*' => [Rule::in(self::STATS)],
            'blocks.*.placement' => ['nullable', Rule::in(['bar', 'section'])],
            'blocks.*.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'blocks.*.ends_on' => ['nullable', 'date_format:Y-m-d'],
            'blocks.*.testimonials' => ['nullable', 'array', 'max:9'],
            'blocks.*.testimonials.*.quote' => ['nullable', 'string', 'max:500'],
            'blocks.*.testimonials.*.name' => ['nullable', 'string', 'max:80'],
            'blocks.*.testimonials.*.role' => ['nullable', 'string', 'max:80'],
            'blocks.*.faqs' => ['nullable', 'array', 'max:12'],
            'blocks.*.faqs.*.question' => ['nullable', 'string', 'max:200'],
            'blocks.*.faqs.*.answer' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Keeps only the fields a section type uses, drops empty values, and
     * keeps list entries that have content.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    public static function clean(array $block): array
    {
        $clean = ['type' => $block['type']];

        foreach (self::FIELDS[$block['type']] ?? [] as $field) {
            $value = $block[$field] ?? null;

            $value = match ($field) {
                'items' => self::strings($value),
                'course_ids', 'teacher_ids', 'show' => array_values(array_unique(self::strings($value))),
                'limit' => $value === null ? null : (int) $value,
                'testimonials' => self::rows($value, ['quote', 'name', 'role'], 'quote'),
                'faqs' => self::rows($value, ['question', 'answer'], 'question'),
                default => $value,
            };

            if ($value !== null) {
                $clean[$field] = $value;
            }
        }

        if (! empty($block['hidden'])) {
            $clean['hidden'] = true;
        }

        return $clean;
    }

    /**
     * The sections a visitor sees: hidden ones and promotions outside their
     * dates are left out.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function visible(array $blocks, ?string $today = null): array
    {
        $today ??= now()->toDateString();

        return array_values(array_filter($blocks, function (array $block) use ($today) {
            if (! empty($block['hidden'])) {
                return false;
            }

            if (($block['type'] ?? null) === 'promo') {
                return (empty($block['starts_on']) || $block['starts_on'] <= $today)
                    && (empty($block['ends_on']) || $block['ends_on'] >= $today);
            }

            return true;
        }));
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $value), fn (string $v) => $v !== ''));
    }

    /**
     * @param  list<string>  $fields
     * @return list<array<string, string>>
     */
    private static function rows(mixed $value, array $fields, string $required): array
    {
        if (! is_array($value)) {
            return [];
        }

        $rows = [];
        foreach ($value as $row) {
            if (! is_array($row) || trim((string) ($row[$required] ?? '')) === '') {
                continue;
            }
            $rows[] = array_combine($fields, array_map(fn (string $f) => trim((string) ($row[$f] ?? '')), $fields));
        }

        return $rows;
    }

    /**
     * The same blocks in a template's suggested order. Nothing is added or
     * removed; types the order does not name, and repeats of a type, keep
     * their relative order after the named ones.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $order
     * @return list<array<string, mixed>>
     */
    public static function arrange(array $blocks, array $order): array
    {
        $rank = array_flip($order);
        $keyed = [];
        foreach ($blocks as $i => $block) {
            $keyed[] = [$rank[$block['type'] ?? ''] ?? count($order), $i, $block];
        }
        usort($keyed, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn (array $k) => $k[2], $keyed);
    }
}
