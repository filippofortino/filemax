import { createElement, Fragment, type ReactNode } from 'react';

export type Locale = 'en' | 'it';
type Replacements = Record<string, string | number>;

/**
 * The language the page speaks. English strings are the keys, as in Laravel's lang/it.json, which
 * HandleInertiaRequests shares once per language; the root layout sets it before each page renders.
 */
let current: { locale: Locale; messages: Record<string, string> } = {
    locale: 'en',
    messages: {},
};

/** English and Italian, each named in its own language. */
export const languages = [
    { value: 'en', label: 'English' },
    { value: 'it', label: 'Italiano' },
] as const;

export function setLocale(
    locale: Locale,
    messages: Record<string, string> | undefined,
): void {
    current = { locale, messages: messages ?? {} };
}

export function locale(): Locale {
    return current.locale;
}

/** The locale for Intl formatters: British English keeps "16 Dec 2026"; Italian gives "16 dic 2026" and "1,68 GB". */
export function intlLocale(): string {
    return current.locale === 'it' ? 'it-IT' : 'en-GB';
}

/** Laravel's __(): the line for `key` in the current language, with each `:name` replaced. */
export function t(key: string, replace: Replacements = {}): string {
    return fill(current.messages[key] ?? key, replace);
}

/** Like t(), with elements in the placeholders: tx('Sent by :name', { name: <strong>{name}</strong> }). */
export function tx(key: string, replace: Record<string, ReactNode>): ReactNode {
    const names = Object.keys(replace).sort((a, b) => b.length - a.length);
    if (names.length === 0) return t(key);
    const parts = (current.messages[key] ?? key).split(
        new RegExp(`:(${names.join('|')})`),
    );
    return createElement(
        Fragment,
        null,
        ...parts.map((part, index) => (index % 2 ? replace[part] : part)),
    );
}

/**
 * Laravel's trans_choice(): "{0} No files|{1} :count file|[2,*] :count files", or plain "one|many".
 * :count comes formatted for the language, so 1284 reads "1,284" or "1.284".
 */
export function tChoice(
    key: string,
    count: number,
    replace: Replacements = {},
): string {
    const segments = (current.messages[key] ?? key).split('|');
    const line =
        segments.map((segment) => matches(segment, count)).find(Boolean) ??
        strip(segments[count === 1 ? 0 : 1] ?? segments[0]);
    return fill(line, {
        count: new Intl.NumberFormat(intlLocale()).format(count),
        ...replace,
    });
}

function matches(segment: string, count: number): string | undefined {
    const [, range, text] =
        /^\s*[{[]([^\]}]*)[}\]]\s?(.*)$/s.exec(segment) ?? [];
    if (range === undefined) return undefined;
    const [from, to = from] = range.split(',').map((bound) => bound.trim());
    return (from === '*' || count >= Number(from)) &&
        (to === '*' || count <= Number(to))
        ? text
        : undefined;
}

function strip(segment: string): string {
    return segment.replace(/^\s*[{[][^\]}]*[}\]]\s?/, '');
}

function fill(line: string, replace: Replacements): string {
    return Object.keys(replace)
        .sort((a, b) => b.length - a.length)
        .reduce(
            (text, name) => text.replaceAll(`:${name}`, String(replace[name])),
            line,
        );
}
