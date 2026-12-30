<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

/** Seuls les libellés de Connect sont traduits. Les profils et les valeurs OpenID restent stables. */
final class I18n {
    private const INDEX = ['en'=>0, 'it'=>1, 'es'=>2, 'de'=>3, 'pt'=>4];

    public static function code(mixed $locale): string {
        if (!is_string($locale) || !preg_match('/\A(fr|en|it|es|de|pt)(?:[-_][a-z0-9]{2,8})*\z/iD', $locale, $m)) return 'fr';
        return strtolower($m[1]);
    }

    /** WordPress applique la langue du site si le compte n'a pas de préférence. */
    public static function language(int $recipient = 0): string {
        if (!function_exists('get_user_locale')) return 'fr';
        return self::code($recipient > 0 ? get_user_locale($recipient) : get_user_locale());
    }

    public static function t(string $key, ?string $locale = null): string {
        $index = self::INDEX[$locale === null ? self::language() : self::code($locale)] ?? null;
        if ($index === null) return $key;
        static $catalogue;
        $catalogue ??= require __DIR__.'/translations.php';
        return $catalogue[$key][$index] ?? $key;
    }

    public static function html(string $key): string {
        return esc_html(self::t($key));
    }

    /** Respecter les libellés personnalisés par le site et les traductions fournies par WordPress. */
    public static function role(string $translated, string $text, string $context, string $domain): string {
        if ($domain !== 'default' || $context !== 'User role' || $translated !== $text) return $translated;
        foreach (Access::ROLES as $slug => $label) {
            if ($slug !== 'administrator' && $text === $label) return self::t($label);
        }
        return $translated;
    }
}
