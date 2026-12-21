<?php

declare(strict_types=1);

return [

    'single' => [

        'label' => 'Remove',

        'modal' => [

            'heading' => 'Remove :label',

            'actions' => [

                'detach' => [
                    'label' => 'Remove',
                ],

            ],

        ],

        'notifications' => [

            'detached' => [
                'title' => 'Removed',
            ],

        ],

    ],

    'multiple' => [

        'label' => 'Remove selected',

        'modal' => [

            'heading' => 'Remove selected :label',

            'actions' => [

                'detach' => [
                    'label' => 'Remove',
                ],

            ],

        ],

        'notifications' => [

            'detached' => [
                'title' => 'Removed',
            ],

        ],

    ],

];
