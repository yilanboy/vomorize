<?php

declare(strict_types=1);

return [
    'title' => '自定义测验',
    'subtitle' => '针对过去已通过第一阶段的单词进行跨分组综合抽测，巩固长期记忆。',
    'unlocked_stat' => '已解锁题库：:words 个单词（共 :groups 个分组）',
    'empty_state' => [
        'title' => '尚未解锁自定义测验',
        'description' => '自定义测验会从您已通过第一阶段（Stage 1）测验的单词中随机出题。只要先完成任意 1 个分组（10 个单词），即可开启自定义测验。',
        'action' => '前往单词等级开始学习',
        'guest_hint' => '免注册即可体验 · 学习进度自动安全保存在本地',
    ],
    'select_count_label' => '选择测验题数',
    'count_options' => [
        10 => '10 题',
        20 => '20 题',
        30 => '30 题',
        50 => '50 题',
        100 => '100 题',
    ],
    'requires_unlock' => '还差 :diff 题解锁',
    'select_mode_label' => '测验题型模式',
    'modes' => [
        'standard' => '一般',
        'standard_desc' => '看词选义、看义选词、听音选义随机混合，快速反应秒答。',
        'listening' => '听力',
        'listening_desc' => '仅出听发音选释义题型，专注强化听觉辨识与即时反应。',
        'sentence_cloze' => '看例句选出正确的单词',
        'sentence_cloze_desc' => '看例句上下文语境挖空选单词，检验真实搭配与理解。',
        'spelling' => '拼写',
        'spelling_desc' => '显示中文意思与词性，输入缺字部分，突破提笔忘字瓶颈。',
    ],
    'start_button' => '开始自定义测验',
    'top_bar' => [
        'leave' => '离开测验',
        'session_badge' => '自定义测验 · 一般模式',
        'session_badge_listening' => '自定义测验 · 听力模式',
        'session_badge_sentence_cloze' => '自定义测验 · 例句填空模式',
        'session_badge_spelling' => '自定义测验 · 拼写模式',
        'leave_dialog' => [
            'title' => '确定要中途离开测验吗？',
            'description' => '若现在离开，本次自定义测验的作答进度将不会被保存。',
            'cancel' => '继续测验',
            'confirm' => '确认离开',
        ],
    ],
    'result' => [
        'title' => '自定义测验完成！',
        'subtitle' => '持续自我抽测能有效巩固长期记忆痕迹。',
        'time_spent' => '作答时间',
        'score_stat' => ':correct / :total 题',
        'btn_retry' => '再测验一次',
        'btn_settings' => '调整测验设置',
        'btn_levels' => '前往单词等级',
        'all_correct' => '太棒了！所有题目全部答对，表现完美！',
        'mistakes_title' => '本次错误单词回顾 (:count)',
        'mistakes_subtitle' => '点击发音按钮可重听单词与语境例句，强化记忆连接',
    ],
];
