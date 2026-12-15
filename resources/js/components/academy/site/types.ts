/**
 * The academy website's section types. A page is an ordered list of these
 * blocks (stored per language in pages.blocks); data sections receive what
 * they show from the server in `sectionData`, read from the academy's own
 * records (app/Modules/Branding/Services/SiteSections.php).
 */
export type SectionType =
    | 'hero'
    | 'categories'
    | 'courses'
    | 'teachers'
    | 'features'
    | 'steps'
    | 'stats'
    | 'promo'
    | 'testimonials'
    | 'faq'
    | 'cta'
    | 'text'
    | 'contact';

export type Testimonial = { quote: string; name: string; role: string };
export type Faq = { question: string; answer: string };
export type StatKey = 'courses' | 'lessons' | 'students' | 'teachers';

export type PageBlock = {
    type: SectionType;
    hidden?: boolean;
    eyebrow?: string | null;
    heading?: string | null;
    body?: string | null;
    cta_label?: string | null;
    cta_href?: string | null;
    cta2_label?: string | null;
    cta2_href?: string | null;
    items?: string[] | null;
    limit?: number | null;
    source?: 'latest' | 'selected' | 'category' | null;
    course_ids?: string[] | null;
    category?: string | null;
    teacher_ids?: string[] | null;
    show?: StatKey[] | null;
    placement?: 'bar' | 'section' | null;
    starts_on?: string | null;
    ends_on?: string | null;
    testimonials?: Testimonial[] | null;
    faqs?: Faq[] | null;
};

export type CourseCardData = {
    id: string;
    slug: string;
    title: string;
    subtitle: string | null;
    level: string;
    grade?: string | null;
    price_minor: number;
    compare_price_minor?: number | null;
    currency: string;
    is_free: boolean;
    cover_url: string | null;
    lessons_count: number;
    duration_seconds?: number;
    category: { name: string; slug: string } | null;
    teachers?: string[];
    /** Average stars and number of visible reviews; null when none. */
    rating?: { average: number; count: number } | null;
};

export type CategoryData = {
    name: string;
    slug: string;
    courses_count: number;
};

export type TeacherCardData = {
    id: string;
    name: string;
    headline: string | null;
    bio: string | null;
    specialties: string | null;
    photo_url: string | null;
    courses_count?: number;
};

export type SectionData =
    | { categories: CategoryData[] }
    | { courses: CourseCardData[] }
    | { teachers: TeacherCardData[] }
    | { stats: Partial<Record<StatKey, number>> }
    | { lead: TeacherCardData | null }
    | null;

/** The ready-made website designs (config m3een.site_templates). */
export type SiteTemplate =
    | 'classic'
    | 'bold'
    | 'minimal'
    | 'school'
    | 'creator';
