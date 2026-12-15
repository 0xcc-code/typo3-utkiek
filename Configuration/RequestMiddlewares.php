<?php

declare(strict_types=1);

use Utkiek\Utkiek\Middleware\VerificationFile;
use Utkiek\Utkiek\Middleware\VerificationMetaTag;

/**
 * Proof of authorization in the frontend: the file below /.well-known/ and
 * the meta tag on the start page.
 */
return [
    'frontend' => [
        'utkiek/verification-file' => [
            'target' => VerificationFile::class,
            'after' => [
                'typo3/cms-frontend/site',
            ],
            'before' => [
                'typo3/cms-frontend/base-redirect-resolver',
            ],
        ],
        'utkiek/verification-meta-tag' => [
            'target' => VerificationMetaTag::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
        ],
    ],
];
