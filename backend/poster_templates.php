<?php
// 收款码海报模板配置（与支付系统 user/assets/js/config.json 一致，按名字选用）
// 居中公式见 模板教程文档.md：qrLeft = (imgWidth - qrWidth)/2，qrTop = (imgHeight - qrHeight)/2
// 只存文件名，路径由 api 在请求时解析，避免加载时触发 open_basedir
return [
    // 电商码：与 config.json 中 dianshangma 一致，模板 3.png 设计尺寸 635×845，二维码落在空白处
    'dianshangma' => [
        'name'       => '电商码',
        'bgFile'     => '3.png',
        'imgWidth'   => 635,
        'imgHeight'  => 845,
        'qrWidth'    => 350,
        'qrHeight'   => 350,
        'qrLeft'     => 140,   // 与 config.json 一致，使二维码落在模板空白区域
        'qrTop'      => 328,
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 700,
    ],
    // 精选商家：与 config.json 中 template_2 一致，模板 2.png 设计尺寸 900×1200
    'template_2' => [
        'name'       => '精选商家',
        'bgFile'     => '2.png',
        'imgWidth'   => 900,
        'imgHeight'  => 1200,
        'qrWidth'    => 500,
        'qrHeight'   => 520,
        'qrLeft'     => 200,
        'qrTop'      => 300,
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 860,
    ],
    // 新模板：可填与设计图一致的尺寸，不填 qrLeft/qrTop 时后端自动居中
    'my_new_tpl' => [
        'name'       => '新模板',
        'bgFile'     => '3.png',
        'imgWidth'   => 635,
        'imgHeight'  => 845,
        'qrWidth'    => 350,
        'qrHeight'   => 350,
        'qrLeft'     => 142,   // (635-350)/2 居中
        'qrTop'      => 247,   // (845-350)/2 居中，可按需微调
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 620,
    ],
];
