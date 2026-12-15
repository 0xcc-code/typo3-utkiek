<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\View;

use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Texts of the extension in the language of the backend user.
 */
final class Translator
{
    public const FILE = 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf';

    public function __construct(private readonly LanguageService $languageService) {}

    /**
     * A text, with placeholders filled in as in sprintf().
     */
    public function get(string $key, string|int ...$arguments): string
    {
        $text = $this->languageService->sL(self::FILE . ':' . $key);
        if ($text === '') {
            $text = $key;
        }
        return $arguments === [] ? $text : vsprintf($text, $arguments);
    }

    /**
     * A text with a number: key.one for exactly one, key.other otherwise.
     */
    public function plural(string $key, int $number): string
    {
        return $this->get($key . ($number === 1 ? '.one' : '.other'), $number);
    }

    /**
     * All texts without placeholders for the templates. Dots in the keys
     * become underscores.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $labels = [];
        foreach ($this->languageService->getLabelsFromResource(substr(self::FILE, 4)) as $key => $text) {
            $labels[str_replace('.', '_', (string)$key)] = (string)$text;
        }
        return $labels;
    }

    public function isGerman(): bool
    {
        return str_starts_with($this->languageService->lang, 'de');
    }
}
