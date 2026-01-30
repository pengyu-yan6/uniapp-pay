<?php
// 收款码海报模板配置（与支付系统 user/assets/js/config.json 一致，按名字选用）
// 居中公式见 模板教程文档.md：qrLeft = (imgWidth - qrWidth)/2，qrTop = (imgHeight - qrHeight)/2
// 只存文件名，路径由 api 在请求时解析，避免加载时触发 open_basedir
return [
    // 电商码：与 config.json 中 dianshangma 一致，模板 3.png 设计尺寸 635×845，二维码落在空白处
    'dianshangma' => [
        'name'       => '电商商家收款码',
        'bgFile'     => '3.png',
        'imgWidth'   => 635,
        'imgHeight'  => 845,
        'qrWidth'    => 350,  // 二维码宽度（px）
        'qrHeight'   => 350,  // 二维码高度（px）
        'qrLeft'     => 140,   //二维码上边距（px）
        'qrTop'      => 328,   ////二维码上边距（px）
        'qrLogoFile' => 'aot_EMan.png',  // 二维码中心 logo（需放 user/imgs/），留空或不存在则不显示
        'qrLogoSize' => 70,   // 中间图标固定 100×100 像素
        'qrLogoRatio'=> 0.15,  
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 700,
    ],
    // 精选商家：与 config.json 中 template_2 一致，模板 2.png 设计尺寸 862×1200
    'template_2' => [
        'name'       => '精选商家',
        'bgFile'     => '2.png',
        'imgWidth'   => 862,
        'imgHeight'  => 1132,
        'qrWidth'    => 380, //二维码宽度（px）
        'qrHeight'   => 380, //二维码高度（px）
        'qrLeft'     => 245, //二维码上边距（px）
        'qrTop'      => 330, //二维码上边距（px）
        'qrLogoFile' => 'aot_EMan.png',  // 二维码中心 logo（需放 user/imgs/），留空或不存在则不显示
        'qrLogoSize' => 70,   // 中间图标固定 100×100 像素
        'qrLogoRatio'=> 0.15,  
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 860,
    ],
    // 新模板：可填与设计图一致的尺寸，不填 qrLeft/qrTop 时后端自动居中
    'my_new_tpl' => [
        'name'       => '小鸡子收银',
        'bgFile'     => '1.png',
        'imgWidth'   => 350,
        'imgHeight'  => 800,
        'qrWidth'    => 210, //二维码宽度（px）
        'qrHeight'   => 320, //二维码高度（px）
        'qrLeft'     => 70,   // 二维码左边距（px） 
        'qrTop'      => 215,   // 二维码上边距（px）
        'qrLogoFile' => 'aot_EMan.png',  // 二维码中心 logo（需放 user/imgs/），留空或不存在则不显示
        'qrLogoSize' => 70,   // 中间图标固定 100×100 像素
        'qrLogoRatio'=> 0.15,  
        'fontFile'   => null,
        'fontSize'   => 0,
        'fontColor'  => '#333333',
        'textY'      => 620,
    ],
];
