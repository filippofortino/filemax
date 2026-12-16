<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Http\Request;
use stdClass;

/** The languages Filemax speaks. English is the source: its strings are the translation keys. */
enum Locale: string
{
    case English = 'en';
    case Italian = 'it';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Someone without an account: the language they picked at the foot of a public page, else their browser's. */
    public static function forGuest(Request $request): self
    {
        $chosen = $request->cookie('locale');

        return self::tryFrom(is_string($chosen) ? $chosen : '') ?? self::from($request->getPreferredLanguage(self::values()) ?? self::English->value);
    }

    /** Each language's name in itself, so people find theirs whatever the page is in. */
    public function label(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Italian => 'Italiano',
        };
    }

    /** The strings the React pages need: lang/it.json for Italian, none for English, which uses its keys as they are. */
    public function messages(): stdClass
    {
        $path = lang_path($this->value.'.json');

        return $this !== self::English && is_file($path) ? (object) json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : (object) [];
    }
}
