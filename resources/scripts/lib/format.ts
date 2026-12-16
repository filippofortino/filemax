import { intlLocale, t } from '@/lib/i18n';
import type { SharedProps } from '@/lib/types';

export function passwordHint(
    requirements: SharedProps['passwordRequirements'],
): string {
    const includes = [
        requirements.mixedCase && t('uppercase and lowercase letters'),
        requirements.numbers && t('a number'),
        requirements.symbols && t('a symbol'),
    ].filter((requirement): requirement is string => Boolean(requirement));

    return includes.length
        ? t('At least :min characters, including :includes.', {
              min: requirements.min,
              includes: new Intl.ListFormat(intlLocale(), {
                  style: 'long',
                  type: 'conjunction',
              }).format(includes),
          })
        : t('At least :min characters.', { min: requirements.min });
}

export function bytes(value: number, digits = 2): string {
    if (!value) return '0 B';
    const unit = Math.min(Math.floor(Math.log(value) / Math.log(1000)), 5);
    return `${new Intl.NumberFormat(intlLocale(), { maximumFractionDigits: digits }).format(value / 1000 ** unit)} ${['B', 'KB', 'MB', 'GB', 'TB', 'PB'][unit]}`;
}
export function date(value: string | null): string {
    return value
        ? new Intl.DateTimeFormat(intlLocale(), {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(value))
        : '—';
}
export function dateTime(value: string | null): string {
    return value
        ? new Intl.DateTimeFormat(intlLocale(), {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          }).format(new Date(value))
        : '—';
}
/** Calendar days from today: 0 today, -1 yesterday, 1 tomorrow. */
export function daysFromToday(value: string): number {
    const midnight = (date: string | number) =>
        new Date(date).setHours(0, 0, 0, 0);
    return Math.round((midnight(value) - midnight(Date.now())) / 86_400_000);
}
export function relativeDay(value: string | null): string {
    if (!value) return '—';
    return new Intl.RelativeTimeFormat(intlLocale(), {
        numeric: 'auto',
    }).format(daysFromToday(value), 'day');
}
export function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .map((part) => part[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
}
