<?php

declare(strict_types=1);

return [
    'hero' => [
        'title' => '记住日常英文单词，不再背了就忘',
        'subtitle' => '在遗忘临界点精准提醒复习，涵盖日常核心与多元主题词库，免注册就能立即开始。',
        'start_learning' => '开始背单词吧',
        'workbench_label' => '单词练习互动工作台',
        'modes' => [
            'intro' => '单词预习',
            'cloze' => '例句填空',
            'spelling' => '拼写测验',
        ],
        'retry' => '重新试答',
    ],
    'srs' => [
        'title' => '在快要忘记的那一刻复习',
        'subtitle' => '依据艾宾浩斯遗忘曲线，人会在短时间内快速遗忘新单词。Vomorize 通过 :stages 阶段间隔算法，在记忆即将衰退前唤醒大脑，把复习时间花在最关键的临界点。',
        'pace_title' => '建议学习节奏：每周新开 3–5 组（30–50 词）',
        'pace_desc' => '每天约 10 分钟即可稳定完成 :total_days 天 :stages 阶段复习，避免后续待复习堆积。',
        'chart_aria' => '传统死记硬背与 Vomorize :stages 阶段间隔复习的记忆保留率对比曲线',
        'legend_srs' => 'Vomorize 间隔复习',
        'legend_cramming' => '传统死记硬背',
        'cramming_summary' => '30 天后仅剩约 14%',
        'srs_summary' => '完成 :stages 阶段达 96% 以上保留率',
        'stage_label' => '第 :stage 阶段',
        'retention_label' => '预估保留率',
        'stages' => [
            1 => [
                'time' => ':days 天后',
                'title' => '睡眠巩固唤醒',
                'desc' => '通过首轮测验并历经完整睡眠后，于 :hours 小时再次提取，锁住初期记忆痕迹。',
                'retention' => '94%',
            ],
            2 => [
                'time' => ':days 天后',
                'title' => '跨越遗忘陡坡',
                'desc' => '相隔 :days 天主动回想，摆脱短期暂存残影，将单词推向中期记忆稳固。',
                'retention' => '95%',
            ],
            3 => [
                'time' => ':days 天后',
                'title' => '跨距直觉强化',
                'desc' => '间隔 :days 天结合听力与释义互测，建立快速且不经翻译的直觉反应。',
                'retention' => '96%',
            ],
            4 => [
                'time' => ':days 天后',
                'title' => '跨周长距提取',
                'desc' => '刻意拉长 :days 天冷却，通过提取难度深化长期神经连接。',
                'retention' => '96%',
            ],
            5 => [
                'time' => ':days 天后',
                'title' => '双周长期检定',
                'desc' => '相隔 :days 天后验证单词留存度，确认真正跨越长期记忆门槛。',
                'retention' => '97%',
            ],
            6 => [
                'time' => '永久精通',
                'title' => '内化为长期词汇',
                'desc' => '历经 :total_days 天间隔淬炼并以 :score 分以上通过第 :stage 阶段，正式纳入永久词汇库。',
                'retention' => '98%',
            ],
        ],
    ],
    'features' => [
        'title' => '把零碎时间变成扎实词汇量',
        'subtitle' => '没有干扰广告与繁杂菜单，打开页面就能直接进入专注练习。',
        'srs_title' => '只在遗忘前提醒，省去重复浪费',
        'srs_desc' => '依循 :stages 阶段科学间隔自动排程，把时间专注在真正需要复习的单词群组。',
        'guest_title' => '免注册立即开始，跨设备自动同步',
        'guest_desc' => '进度实时保存在本地数据库，登录账号后自动合并云端记录，手机与电脑无缝衔接。',
        'quiz_title' => '多元题型实战检验，杜绝猜题错觉',
        'quiz_desc' => '结合看词选义、听音选义、例句填空与积木拼写，作答前隐藏词性确保真正记住。',
        'mobile_title' => '单手顺畅操作，日夜主题清晰耐看',
        'mobile_desc' => '为通勤与碎片时间设计的操作动线，搭配原生浅色与深色模式，长时间阅读不刺眼。',
    ],
    'levels' => [
        'title' => '循序渐进的单词分级与主题词库',
        'subtitle' => '以每组 :words 个单词为轻量单元，从日常核心分级到多元主题词库，让每次练习都富有节奏。',
        'level_label' => '等级 :id',
        'words_count' => ':count 词',
        'groups_count' => ':count 组',
        'explore_level' => '开始练习',
        'browse_all_title' => '探索完整单词等级、主题词库与个人学习进度',
        'browse_all_action' => '前往等级列表',
    ],
    'cta' => [
        'title' => '今天花十分钟，开始第一组单词',
        'subtitle' => '免注册、无广告、进度自动保存在本地，打开就能直接练习。',
        'start_now' => '开始背第一个单词',
    ],
];
