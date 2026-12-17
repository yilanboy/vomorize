<?php

declare(strict_types=1);

return [
    'status' => [
        'all' => 'すべて',
        'ready' => '開始可能',
        'cooldown' => 'クールダウン中',
        'not_started' => '未学習',
        'completed' => '完了済み',
    ],
    'levels' => [
        'title' => '単語レベル',
        'subtitle' => '段階別の基礎レベルからテーマ別まで、目的に合わせて学べる単語カリキュラム。',
        'weekly_pace_title' => 'おすすめペース：週に 3〜5 グループ（30〜50語）',
        'weekly_pace_desc' => '1日約10分の復習で無理なく定着させ、復習の溜まりすぎを防ぎます。',
        'level_badge' => 'レベル :id',
        'stats' => ':words 語 · :groups グループ',
        'mastery' => '習得率 :rate%',
        'overall_mastery' => '全体の重要単語習得率',
    ],
    'level' => [
        'title' => ':name',
        'subtitle' => '重要単語 :words 語を全 :groups ユニット（1グループ:per_group語）で学習します。',
        'breadcrumb_levels' => '単語レベル',
        'filters' => [
            'all' => 'すべて (:count)',
            'ready' => '開始可能 (:count)',
            'cooldown' => 'クールダウン中 (:count)',
            'not_started' => '未学習 (:count)',
            'completed' => '完了済み (:count)',
        ],
        'card_aria' => 'グループ :number、状態: :status',
        'empty_filter' => '「:filter」状態のユニットはありません。',
        'show_all' => 'すべてのユニットを表示',
        'ready_label' => 'すぐに開始可能',
        'completed_label' => '完全習得済み',
        'not_started_label' => '未学習',
    ],
    'group' => [
        'title' => ':level_name · グループ :sequence',
        'breadcrumb_levels' => '単語レベル',
        'breadcrumb_group' => 'グループ :sequence',
        'play_word_audio' => '単語の発音を再生',
        'play_sentence_audio' => '例文の発音を再生',
        'prev_group' => '前のグループ',
        'next_group' => '次のグループ',
        'stage_indicator' => 'ステージ :stage / :total',
        'stage_completed' => '全:totalステージ完了済み',
        'sticky_bar' => [
            'summary' => 'グループ :sequence · 重要単語 :count 語',
            'start_stage_1' => '第1ステージテストを開始 (Stage 1)',
            'start_review' => '復習テストを開始',
            'cooldown' => 'クールダウン中 (:time)',
            'mastered' => 'セルフテストを受ける',
        ],
    ],
    'intro' => [
        'top_bar' => [
            'leave' => '終了',
            'leave_dialog_title' => '今回の学習を中断しますか？',
            'leave_dialog_desc' => '途中で終了すると、現在のテスト進捗は保存されず最初からやり直しになります。',
            'leave_dialog_cancel' => '学習を続ける',
            'leave_dialog_confirm' => '終了する',
        ],
        'card' => [
            'badge' => '単語予習',
            'play_word' => '単語を再生',
            'play_sentence' => '例文を再生',
            'definition_label' => '日本語の意味',
            'example_label' => '例文',
            'continue' => '覚えた・次へ',
        ],
    ],
];
