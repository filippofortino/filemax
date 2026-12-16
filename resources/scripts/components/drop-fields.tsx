import {
    File01Icon,
    Image01Icon,
    Video01Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { useState, type ReactNode, type Ref } from 'react';
import { ErrorMessage } from '@/components/filemax';
import { acceptedList, MAX_FILE_SIZE } from '@/lib/drop';
import { bytes } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { DropFileType, DropRules } from '@/lib/types';
export type Unit = 'MB' | 'GB';

const presets = () =>
    [
        { type: 'documents', label: t('Documents'), icon: File01Icon },
        { type: 'images', label: t('Images'), icon: Image01Icon },
        { type: 'videos', label: t('Videos'), icon: Video01Icon },
    ] as const;

function toBytes(value: string, unit: Unit): number | null {
    return value.trim() === ''
        ? null
        : Math.round(parseFloat(value) * (unit === 'GB' ? 1e9 : 1e6));
}

/** A saved size back into the field: whole gigabytes read as GB, anything else as MB. */
function fromBytes(size: number | null): [string, Unit] {
    if (size === null) return ['', 'GB'];
    return size % 1e9 === 0
        ? [String(size / 1e9), 'GB']
        : [String(size / 1e6), 'MB'];
}

/** The size, type and extension fields' state, with the same checks the server runs. */
export function useDropRules(initial?: DropRules) {
    const [initialFile, initialFileUnit] = fromBytes(
        initial?.max_file_size ?? null,
    );
    const [initialTotal, initialTotalUnit] = fromBytes(
        initial?.max_submission_size ?? null,
    );
    const [maxFile, setMaxFile] = useState(initialFile);
    const [maxFileUnit, setMaxFileUnit] = useState<Unit>(initialFileUnit);
    const [maxTotal, setMaxTotal] = useState(initialTotal);
    const [maxTotalUnit, setMaxTotalUnit] = useState<Unit>(initialTotalUnit);
    const [fileTypes, setFileTypes] = useState<DropFileType[]>(
        initial?.file_types ?? [],
    );
    const [custom, setCustom] = useState(
        initial?.extensions.map((extension) => `.${extension}`).join(', ') ??
            '',
    );

    const perFile = toBytes(maxFile, maxFileUnit);
    const total = toBytes(maxTotal, maxTotalUnit);
    const fileError =
        perFile === null
            ? ''
            : !(perFile > 0)
              ? t('Enter a size above 0.')
              : perFile > MAX_FILE_SIZE
                ? t('Filemax accepts files up to 100 GB. Enter 100 GB or less.')
                : '';
    const totalError =
        total === null
            ? ''
            : !(total > 0)
              ? t('Enter a size above 0.')
              : perFile !== null && !fileError && total < perFile
                ? t('Make it at least the size per file, :size.', {
                      size: bytes(perFile),
                  })
                : '';
    const rules: DropRules = {
        max_file_size: fileError ? null : perFile,
        max_submission_size: totalError ? null : total,
        file_types: fileTypes,
        extensions: [
            ...new Set(
                custom
                    .split(/[\s,]+/)
                    .map((extension) =>
                        extension.replace(/^\.+/, '').toLowerCase(),
                    )
                    .filter(Boolean),
            ),
        ],
    };
    // Same rule as the server, so a bad extension is caught beside its field.
    const extensionsError = rules.extensions.some(
        (extension) => !/^[a-z0-9]{1,16}$/.test(extension),
    )
        ? t('Use letters and numbers only for extensions, like .indd or .zip.')
        : rules.extensions.length > 20
          ? t('Add up to 20 extensions.')
          : '';

    return {
        maxFile,
        setMaxFile,
        maxFileUnit,
        setMaxFileUnit,
        maxTotal,
        setMaxTotal,
        maxTotalUnit,
        setMaxTotalUnit,
        fileTypes,
        setFileTypes,
        custom,
        setCustom,
        fileError,
        totalError,
        extensionsError,
        rules,
        accepted: acceptedList(rules),
    };
}

export function SizeField({
    id,
    label,
    note,
    value,
    onValueChange,
    unit,
    onUnitChange,
    error,
    ref,
    disabled,
}: {
    id: string;
    label: string;
    note: ReactNode;
    value: string;
    onValueChange: (value: string) => void;
    unit: Unit;
    onUnitChange: (unit: Unit) => void;
    error?: string;
    ref?: Ref<HTMLInputElement>;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-2">
            <label className="text-sm font-semibold" htmlFor={id}>
                {label}
            </label>
            <div className="flex gap-2">
                <input
                    ref={ref}
                    id={id}
                    type="number"
                    min="0"
                    step="any"
                    inputMode="decimal"
                    className="flex-1"
                    aria-invalid={!!error}
                    aria-describedby={`${id}-note`}
                    value={value}
                    onChange={(event) => onValueChange(event.target.value)}
                    disabled={disabled}
                />
                <select
                    aria-label={t('Unit for :field', {
                        field: label.toLowerCase(),
                    })}
                    className="w-21 shrink-0"
                    value={unit}
                    onChange={(event) =>
                        onUnitChange(event.target.value as Unit)
                    }
                    disabled={disabled}
                >
                    <option value="MB">{t('MB')}</option>
                    <option value="GB">{t('GB')}</option>
                </select>
            </div>
            {error ? (
                <ErrorMessage id={`${id}-note`}>{error}</ErrorMessage>
            ) : (
                <p id={`${id}-note`} className="text-sm text-muted-foreground">
                    {note}
                </p>
            )}
        </div>
    );
}

export function FileTypeFields({
    value,
    onChange,
    accepted,
    error,
    disabled,
}: {
    value: DropFileType[];
    onChange: (value: DropFileType[]) => void;
    accepted: string[];
    error?: string;
    disabled?: boolean;
}) {
    return (
        <fieldset aria-describedby="types-note">
            <legend className="mb-2.5 text-sm font-semibold">
                {t('Allowed file types')}
            </legend>
            <div className="flex flex-wrap gap-2">
                {presets().map((preset) => (
                    <label
                        key={preset.type}
                        className="inline-flex h-10 cursor-pointer items-center gap-2 rounded-full border border-input px-3 has-checked:border-primary has-checked:bg-primary/5 has-checked:font-semibold has-checked:text-primary has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary has-disabled:cursor-not-allowed"
                    >
                        <input
                            type="checkbox"
                            className="sr-only"
                            checked={value.includes(preset.type)}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...value, preset.type]
                                        : value.filter(
                                              (type) => type !== preset.type,
                                          ),
                                )
                            }
                            disabled={disabled}
                        />
                        <HugeiconsIcon
                            icon={preset.icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {preset.label}
                    </label>
                ))}
            </div>
            {error ? (
                <div className="mt-2.5">
                    <ErrorMessage id="types-note">{error}</ErrorMessage>
                </div>
            ) : (
                <p
                    id="types-note"
                    className="mt-2.5 text-sm wrap-anywhere text-muted-foreground"
                >
                    {accepted.length
                        ? t('Accepts :types.', { types: accepted.join(', ') })
                        : t(
                              'Any file type is accepted. Pick a preset or add extensions to narrow it.',
                          )}
                </p>
            )}
        </fieldset>
    );
}

export function ExtensionsField({
    value,
    onChange,
    error,
    ref,
    disabled,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    ref?: Ref<HTMLInputElement>;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-2">
            <label className="text-sm font-semibold" htmlFor="custom-types">
                {t('Other extensions')}
            </label>
            <input
                ref={ref}
                id="custom-types"
                placeholder={t('.indd, .zip')}
                autoComplete="off"
                spellCheck={false}
                aria-describedby="custom-note"
                aria-invalid={!!error}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
            />
            {error ? (
                <ErrorMessage id="custom-note">{error}</ErrorMessage>
            ) : (
                <p id="custom-note" className="text-sm text-muted-foreground">
                    {t(
                        'Separate them with commas. They’re added to the types you picked.',
                    )}
                </p>
            )}
        </div>
    );
}
