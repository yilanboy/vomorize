<?php

declare(strict_types=1);

return [
    'status' => [
        'all' => '全部',
        'ready' => '可以开始',
        'cooldown' => '冷却中',
        'not_started' => '尚未开始',
        'completed' => '已经完成',
    ],
    'levels' => [
        'title' => '单词等级',
        'subtitle' => '循序渐进的分级与多元主题单词库，按你的目标自由挑选练习。',
        'weekly_pace_title' => '建议节奏：每周新开 3–5 组（30–50 词）',
        'weekly_pace_desc' => '每日复习约 10 分钟，维持稳定记忆节奏并避免后续待复习堆积。',
        'level_badge' => '等级 :id',
        'stats' => ':words 词 · :groups 组',
        'mastery' => '已掌握 :rate%',
        'overall_mastery' => '全站核心单词掌握度',
    ],
    'level' => [
        'title' => ':name',
        'subtitle' => '核心常用 :words 个单词，共 :groups 个学习单元（每组 :per_group 词）。',
        'breadcrumb_levels' => '单词等级',
        'filters' => [
            'all' => '全部 (:count)',
            'ready' => '可以开始 (:count)',
            'cooldown' => '冷却中 (:count)',
            'not_started' => '尚未开始 (:count)',
            'completed' => '已经完成 (:count)',
        ],
        'card_aria' => '第 :number 组，状态：:status',
        'empty_filter' => '目前没有“:filter”状态的单元。',
        'show_all' => '显示全部单元',
        'ready_label' => '可立即开始',
        'completed_label' => '已达永久记忆',
        'not_started_label' => '尚未开始',
    ],
    'group' => [
        'title' => ':level_name · 第 :sequence 组',
        'breadcrumb_levels' => '单词等级',
        'breadcrumb_group' => '第 :sequence 组',
        'play_word_audio' => '播放单词发音',
        'play_sentence_audio' => '播放例句发音',
        'prev_group' => '上一组',
        'next_group' => '下一组',
        'stage_indicator' => '第 :stage / :total 阶段',
        'stage_completed' => '已完成全部 :total 阶段',
        'sticky_bar' => [
            'summary' => '第 :sequence 组 · :count 个核心单词',
            'start_stage_1' => '开始第一阶段测验 (Stage 1)',
            'start_review' => '开始复习测验',
            'cooldown' => '冷却中 (:time)',
            'mastered' => '随时自我测验',
        ],
    ],
    'intro' => [
        'top_bar' => [
            'leave' => '离开',
            'leave_dialog_title' => '确定要放弃本次学习？',
            'leave_dialog_desc' => '离开后当前的测验进度将不会被保存，需要重新开始。',
            'leave_dialog_cancel' => '继续学习',
            'leave_dialog_confirm' => '确认离开',
        ],
        'card' => [
            'badge' => '单词预习',
            'play_word' => '单词发音',
            'play_sentence' => '例句发音',
            'definition_label' => '中文释义',
            'example_label' => '语境例句',
            'continue' => '我记住了，下一题',
        ],
    ],
];
