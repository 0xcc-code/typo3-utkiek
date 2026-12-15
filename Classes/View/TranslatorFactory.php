<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\View;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

class TranslatorFactory
{
    public function __construct(private readonly LanguageServiceFactory $languageServiceFactory) {}

    /**
     * Texts in the language of the backend user of the current request.
     */
    public function forBackendUser(): Translator
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        if (!$languageService instanceof LanguageService) {
            $languageService = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);
        }
        return new Translator($languageService);
    }

    /**
     * Texts in a given language, e.g. "de" or "default" (English).
     */
    public function forLanguage(string $language): Translator
    {
        return new Translator($this->languageServiceFactory->create($language));
    }
}
