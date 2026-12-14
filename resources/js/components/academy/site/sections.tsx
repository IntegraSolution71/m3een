import { useSiteTemplate } from '@/hooks/use-site-template';
import { AcademyBenefits } from './benefits';
import { AcademyCategoryGrid } from './category-grid';
import { AcademyContactSection } from './contact-section';
import { AcademyCourseGrid } from './course-grid';
import { AcademyCta, AcademyText } from './cta';
import { AcademyFaq } from './faq';
import { AcademyHero } from './hero';
import { AcademyInstructorSection } from './instructor-section';
import { AcademyLearningJourney } from './learning-journey';
import { AcademyPromotionalBanner } from './promotional-banner';
import { AcademyStats } from './stats';
import { AcademyTestimonials } from './testimonials';
import type { PageBlock, SectionData } from './types';

/**
 * Renders an academy page from its sections. The same components render
 * every academy; only the blocks, the data and the brand differ. Data
 * sections with nothing to show render nothing.
 *
 * Promotion bars are lifted above everything else on the page.
 */
export function AcademySections({
    blocks,
    data,
}: {
    blocks: PageBlock[];
    data: SectionData[];
}) {
    const template = useSiteTemplate();
    const items = blocks.map((block, i) => ({
        block,
        data: data[i] ?? null,
        key: i,
    }));
    const bars = items.filter(
        (x) => x.block.type === 'promo' && x.block.placement === 'bar',
    );
    // School's hero already carries the figures strip; a stats section
    // after it would repeat the same numbers.
    const heroHasStats =
        template === 'school' &&
        items.some(
            (x) => x.block.type === 'hero' && x.data && 'stats' in x.data,
        );
    const rest = items.filter(
        (x) =>
            !(x.block.type === 'promo' && x.block.placement === 'bar') &&
            !(heroHasStats && x.block.type === 'stats'),
    );

    return (
        <>
            {bars.map((x) => (
                <AcademyPromotionalBanner key={x.key} block={x.block} />
            ))}
            {rest.map((x, i) => (
                <Section
                    key={x.key}
                    block={x.block}
                    data={x.data}
                    first={i === 0}
                />
            ))}
        </>
    );
}

function Section({
    block,
    data,
    first,
}: {
    block: PageBlock;
    data: SectionData;
    first: boolean;
}) {
    switch (block.type) {
        case 'hero':
            return (
                <AcademyHero
                    block={block}
                    as={first ? 'h1' : 'h2'}
                    data={data}
                />
            );
        case 'categories':
            return (
                <AcademyCategoryGrid
                    block={block}
                    categories={
                        data && 'categories' in data ? data.categories : []
                    }
                />
            );
        case 'courses':
            return (
                <AcademyCourseGrid
                    block={block}
                    courses={data && 'courses' in data ? data.courses : []}
                />
            );
        case 'teachers':
            return (
                <AcademyInstructorSection
                    block={block}
                    teachers={data && 'teachers' in data ? data.teachers : []}
                />
            );
        case 'stats':
            return (
                <AcademyStats
                    block={block}
                    stats={data && 'stats' in data ? data.stats : {}}
                />
            );
        case 'features':
            return <AcademyBenefits block={block} />;
        case 'steps':
            return <AcademyLearningJourney block={block} />;
        case 'promo':
            return <AcademyPromotionalBanner block={block} />;
        case 'testimonials':
            return <AcademyTestimonials block={block} />;
        case 'faq':
            return <AcademyFaq block={block} />;
        case 'contact':
            return <AcademyContactSection block={block} first={first} />;
        case 'cta':
            return <AcademyCta block={block} />;
        default:
            return <AcademyText block={block} first={first} />;
    }
}
