import { bytes } from '@/lib/format';
import { intlLocale, t } from '@/lib/i18n';
import type { DropFileType, DropRules } from '@/lib/types';

/** Filemax's own per-file limit; a Drop can lower it, never raise it. */
export const MAX_FILE_SIZE = 100e9;

/** How each preset reads on screen. Matching uses the server's extension lists. */
export const FILE_TYPE_LABELS: Record<DropFileType, string[]> = {
    documents: [
        'PDF',
        'DOC',
        'DOCX',
        'XLS',
        'XLSX',
        'PPT',
        'PPTX',
        'TXT',
        'CSV',
    ],
    images: ['JPG', 'PNG', 'HEIC', 'GIF', 'WebP', 'SVG', 'PSD', 'AI'],
    videos: ['MP4', 'MOV', 'AVI', 'WebM', 'MKV'],
};
const FILE_TYPE_ORDER: DropFileType[] = ['documents', 'images', 'videos'];

function typeWord(type: DropFileType): string {
    return {
        documents: () => t('documents'),
        images: () => t('images'),
        videos: () => t('videos'),
    }[type]();
}

function typeNoun(type: DropFileType): string {
    return {
        documents: () => t('a document'),
        images: () => t('an image'),
        videos: () => t('a video'),
    }[type]();
}

function join(items: string[], word: 'and' | 'or'): string {
    return new Intl.ListFormat(intlLocale(), {
        type: word === 'and' ? 'conjunction' : 'disjunction',
    }).format(items);
}

function pickedTypes(rules: DropRules): DropFileType[] {
    return FILE_TYPE_ORDER.filter((type) => rules.file_types.includes(type));
}

/** "Images and videos", "Documents and .indd", or null when any type is accepted. */
export function typesLabel(rules: DropRules): string | null {
    const words = [
        ...pickedTypes(rules).map(typeWord),
        ...rules.extensions.map((extension) => `.${extension}`),
    ];
    if (!words.length) return null;
    const label = join(words, 'and');
    return label.charAt(0).toUpperCase() + label.slice(1);
}

/** The accepted extensions as the design lists them: "JPG, PNG, …, .indd". */
export function acceptedList(rules: DropRules): string[] {
    return [
        ...pickedTypes(rules).flatMap((type) => FILE_TYPE_LABELS[type]),
        ...rules.extensions.map((extension) => `.${extension}`),
    ];
}

export function fileSizeLimit(rules: DropRules): number {
    return rules.max_file_size ?? MAX_FILE_SIZE;
}

/** "Images and videos · up to 2 GB per file", the one-line summary of a Drop. */
export function rulesSummary(rules: DropRules, withTotal = false): string {
    return [
        typesLabel(rules) ?? t('Any file type'),
        t('up to :size per file', { size: bytes(fileSizeLimit(rules)) }),
        ...(withTotal && rules.max_submission_size
            ? [
                  t(':size per submission', {
                      size: bytes(rules.max_submission_size),
                  }),
              ]
            : []),
    ].join(' · ');
}

function extensionOf(name: string): string {
    const dot = name.lastIndexOf('.');
    return dot > 0 ? name.slice(dot + 1).toLowerCase() : '';
}

/**
 * Why a picked file won't be sent, or '' when it fits. Checks run in order: type, size, then the running
 * total of the files accepted before it, so a later small file can still fit after a big one is rejected.
 */
export function rejectReason(
    file: { name: string; size: number },
    rules: DropRules & { accepted_extensions: string[] },
    acceptedSoFar: number,
): string {
    if (
        rules.accepted_extensions.length &&
        !rules.accepted_extensions.includes(extensionOf(file.name))
    ) {
        const types = pickedTypes(rules);
        if (rules.extensions.length || !types.length)
            return t('Not a file type this Drop accepts');
        return t('Not :types', { types: join(types.map(typeNoun), 'or') });
    }
    if (file.size > fileSizeLimit(rules))
        return t('Over :size', { size: bytes(fileSizeLimit(rules)) });
    if (
        rules.max_submission_size !== null &&
        acceptedSoFar + file.size > rules.max_submission_size
    )
        return t('Over the :size total', {
            size: bytes(rules.max_submission_size),
        });
    return '';
}

/** A first guess at a Drop link handle: the first name, lowercased, letters and digits only. */
export function suggestedHandle(name: string): string {
    return (name.trim().split(/\s+/)[0] ?? '')
        .normalize('NFD')
        .replace(/[^A-Za-z0-9]/g, '')
        .toLowerCase()
        .slice(0, 30);
}
