<?php

declare(strict_types=1);

return [
    'status' => [
        'all' => '全部',
        'ready' => '可以開始',
        'cooldown' => '冷卻中',
        'not_started' => '尚未開始',
        'completed' => '已經完成',
    ],
    'levels' => [
        'title' => '單字等級',
        'subtitle' => '循序漸進的分級與多元主題單字庫，依你的目標自由挑選練習。',
        'weekly_pace_title' => '建議節奏：每週新開 3–5 組（30–50 字）',
        'weekly_pace_desc' => '每日複習約 10 分鐘，維持穩定記憶節奏並避免後續待複習堆積。',
        'level_badge' => '等級 :id',
        'stats' => ':words 字 · :groups 組',
        'mastery' => '已掌握 :rate%',
        'overall_mastery' => '全站核心單字掌握度',
    ],
    'level' => [
        'title' => ':name',
        'subtitle' => '核心常用 :words 單字，共 :groups 個學習單元（每組 :per_group 字）。',
        'breadcrumb_levels' => '單字等級',
        'filters' => [
            'all' => '全部 (:count)',
            'ready' => '可以開始 (:count)',
            'cooldown' => '冷卻中 (:count)',
            'not_started' => '尚未開始 (:count)',
            'completed' => '已經完成 (:count)',
        ],
        'card_aria' => '第 :number 組，狀態：:status',
        'empty_filter' => '目前沒有「:filter」狀態的單元。',
        'show_all' => '顯示全部單元',
        'ready_label' => '可立即開始',
        'completed_label' => '已達永久記憶',
        'not_started_label' => '尚未開始',
    ],
    'group' => [
        'title' => ':level_name · 第 :sequence 組',
        'breadcrumb_levels' => '單字等級',
        'breadcrumb_group' => '第 :sequence 組',
        'play_word_audio' => '播放單字發音',
        'play_sentence_audio' => '播放例句發音',
        'prev_group' => '上一組',
        'next_group' => '下一組',
        'stage_indicator' => '第 :stage / :total 階段',
        'stage_completed' => '已完成全部 :total 階段',
        'sticky_bar' => [
            'summary' => '第 :sequence 組 · :count 個核心單字',
            'start_stage_1' => '開始第一階段測驗 (Stage 1)',
            'start_review' => '開始複習測驗',
            'cooldown' => '冷卻中 (:time)',
            'mastered' => '隨時自我測驗',
        ],
    ],
    'intro' => [
        'top_bar' => [
            'leave' => '離開',
            'leave_dialog_title' => '確定要放棄本次學習？',
            'leave_dialog_desc' => '離開後目前的測驗進度將不會被儲存，需要重新開始。',
            'leave_dialog_cancel' => '繼續學習',
            'leave_dialog_confirm' => '確認離開',
        ],
        'card' => [
            'badge' => '單字預習',
            'play_word' => '單字發音',
            'play_sentence' => '例句發音',
            'definition_label' => '中文釋義',
            'example_label' => '情境例句',
            'continue' => '我記住了，下一題',
        ],
    ],
];
