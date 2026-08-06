<?php

return [

    /*
    |--------------------------------------------------------------------------
    | DomPDF — Configuration DGTT Hub
    |--------------------------------------------------------------------------
    */

    'show_warnings'   => env('DOMPDF_SHOW_WARNINGS', false),
    'public_path'     => null,
    'convert_entities'=> true,

    'options' => [
        'font_dir'                       => storage_path('fonts/'),
        'font_cache'                     => storage_path('fonts/'),
        'temp_dir'                       => sys_get_temp_dir(),
        'chroot'                         => realpath(base_path()),
        'allowed_protocols'              => [
            'file://' => ['rules' => []],
            'http://' => ['rules' => []],
            'https://' => ['rules' => []],
        ],
        'log_output_file'                => null,
        'font_height_ratio'              => 1.1,
        'enable_font_subsetting'         => false,
        'pdf_backend'                    => 'CPDF',
        'default_media_type'             => 'screen',
        'default_paper_size'             => 'a4',
        'default_paper_orientation'      => 'portrait',
        'default_font'                   => 'DejaVu Sans',
        'dpi'                            => 96,
        'enable_php'                     => false,
        'enable_javascript'              => true,
        'enable_remote'                  => false,
        'allowed_remote_hosts'           => null,
        'font_height_ratio'              => 1.1,
        'is_html5_parser_enabled'        => true,
        'is_font_subsetting_enabled'     => false,
        'debugPng'                       => false,
        'debugKeepTemp'                  => false,
        'debugCss'                       => false,
        'debugLayout'                    => false,
        'debugLayoutLines'               => true,
        'debugLayoutBlocks'              => true,
        'debugLayoutInline'              => true,
        'debugLayoutPaddingBox'          => true,
        'pdf_unicode'                    => true,
        'pdflib_license'                 => '',
        'admin_username'                 => 'user',
        'admin_password'                 => 'password',
    ],
];
