<?php

declare(strict_types=1);

return [

    'single' => [

        'label' => 'Remove',

        'modal' => [

            'heading' => 'Remove :label',

            'actions' => [

                'dissociate' => [
                    'label' => 'Remove',
                ],

            ],

        ],

        'notifications' => [

            'dissociated' => [
                'title' => 'Removed',
            ],

        ],

    ],

    'multiple' => [

        'label' => 'Remove selected',

        'modal' => [

            'heading' => 'Remove selected :label',

            'actions' => [

                'dissociate' => [
                    'label' => 'Remove',
                ],

            ],

        ],

        'notifications' => [

            'dissociated' => [
                'title' => 'Removed',
            ],

        ],

    ],

];
