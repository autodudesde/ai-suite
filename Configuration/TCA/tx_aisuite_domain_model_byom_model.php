<?php

declare(strict_types=1);

use AutoDudes\AiSuite\Service\ByomIconService;
use AutoDudes\AiSuite\Tca\ByomBookingItemsProcFunc;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;

/*
 *
 * This file is part of the "ai_suite" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 *
 */

$ll = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_tca.xlf:aiSuite.byom.';

return [
    'ctrl' => [
        'title' => $ll.'title',
        'label' => 'title',
        'label_alt' => 'api_model',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'sortby' => 'sorting',
        'delete' => 'deleted',
        'rootLevel' => -1,
        'adminOnly' => true,
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'iconfile' => 'EXT:ai_suite/Resources/Public/Icons/Models/Byom.svg',
    ],
    'types' => [
        '1' => [
            'showitem' => '
                title, icon_file, booking, purpose, api_model, api_key, api_version,
                --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.access, hidden,',
        ],
    ],
    'columns' => [
        'hidden' => [
            'exclude' => true,
            'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.hidden',
            'config' => [
                'type' => 'check',
            ],
        ],
        'title' => [
            'label' => $ll.'field.title',
            'description' => $ll.'field.title.description',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 80,
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'icon_file' => [
            'label' => $ll.'field.iconFile',
            'description' => $ll.'field.iconFile.description',
            'config' => [
                'type' => 'file',
                'maxitems' => 1,
                'allowed' => ByomIconService::ALLOWED_EXTENSIONS,
            ],
        ],
        'booking' => [
            'label' => $ll.'field.booking',
            'description' => $ll.'field.booking.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'itemsProcFunc' => ByomBookingItemsProcFunc::class.'->getBookingItems',
                'default' => 0,
                'minitems' => 1,
            ],
        ],
        'purpose' => [
            'label' => $ll.'field.purpose',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll.'field.purpose.text', 'value' => ByomIdentifierUtility::PURPOSE_TEXT],
                    ['label' => $ll.'field.purpose.image', 'value' => ByomIdentifierUtility::PURPOSE_IMAGE],
                ],
                'default' => ByomIdentifierUtility::PURPOSE_TEXT,
            ],
        ],
        'api_model' => [
            'label' => $ll.'field.apiModel',
            'description' => $ll.'field.apiModel.description',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 200,
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'api_key' => [
            'label' => $ll.'field.apiKey',
            'config' => [
                'type' => 'password',
                'hashed' => false,
                'size' => 40,
                'required' => true,
            ],
        ],
        'api_version' => [
            'label' => $ll.'field.apiVersion',
            'description' => $ll.'field.apiVersion.description',
            'config' => [
                'type' => 'input',
                'size' => 20,
                'max' => 30,
                'eval' => 'trim',
                'placeholder' => '2024-10-21',
            ],
        ],
    ],
];
