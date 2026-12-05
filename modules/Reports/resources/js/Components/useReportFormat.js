import { usePage } from '@inertiajs/vue3';
import { useMoney } from '@/Composables/useMoney';

/** Number and date formats shared by the report pages (Latin digits, shop locale for names). */
export function useReportFormat() {
    const page = usePage();
    const { money, major } = useMoney();
    const locale = () => (page.props.app?.locale === 'ar' ? 'ar-IQ-u-nu-latn' : 'en');
    const compactFmt = new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 });
    const parse = (d) => new Date(`${d}T00:00:00`);

    return {
        money,
        compact: (minor) => compactFmt.format(Number(major(minor))),
        dayLong: (d) => new Intl.DateTimeFormat(locale(), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }).format(parse(d)),
        // Axis labels sit in a left-to-right chart: plain day/month, no bidi marks.
        dayShort: (d) => `${Number(d.slice(8, 10))}/${Number(d.slice(5, 7))}`,
        hour: (h) => `${String(h).padStart(2, '0')}:00`,
        percent: (v) => (v === null || v === undefined ? '—' : `${v}%`),
    };
}
