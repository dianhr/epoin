<?php

/**
 * File Konfigurasi Aplikasi
 * Tempat untuk menyimpan konstanta dan pengaturan global.
 */

// Definisikan konstanta untuk link eksternal yang akan muncul di sidebar guru
define('EXTERNAL_LINKS', [
    [
        'label' => 'eLearning',
        'url'   => 'http://103.130.182.241:8017',
        'icon'  => 'fas fa-laptop-code icon-red'
    ],
    [
        'label' => 'eRapor 2026',
        'url'   => 'http://103.130.182.241:3154',
        'icon'  => 'fas fa-clipboard-list icon-blue'
    ],
    [
        'label' => 'eRapor 2025',
        'url'   => 'http://103.130.182.241:8123',
        'icon'  => 'fas fa-clipboard-check icon-purple'
    ],
    [
        'label' => 'Dapodik',
        'url'   => 'http://103.130.182.241:5774',
        'icon'  => 'fas fa-school icon-green'
    ],
    [
        'label' => 'Info GTK',
        'url'   => 'https://info.gtk.kemendikdasmen.go.id/',
        'icon'  => 'fas fa-id-card icon-orange'
    ]
]);