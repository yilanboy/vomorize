<?php

declare(strict_types=1);

return [
    'title' => 'カスタムクイズ',
    'subtitle' => '第1ステージをクリアした単語からグループ横断で出題し、長期記憶をさらに固めます。',
    'unlocked_stat' => '解放済み問題プール：:words 語（計 :groups グループ）',
    'empty_state' => [
        'title' => 'カスタムクイズはまだ解放されていません',
        'description' => 'カスタムクイズでは、第1ステージ (Stage 1) に合格した単語からランダムに出題されます。まずはいずれか1グループ（10単語）をクリアすると解放されます。',
        'action' => '単語レベルから学習を始める',
        'guest_hint' => '登録不要で体験可能 · 学習進捗は端末に自動保存されます',
    ],
    'select_count_label' => '出題数を選択',
    'count_options' => [
        10 => '10 問',
        20 => '20 問',
        30 => '30 問',
        50 => '50 問',
        100 => '100 問',
    ],
    'requires_unlock' => '解放まであと :diff 語',
    'select_mode_label' => '出題モード',
    'modes' => [
        'standard' => 'スタンダード',
        'standard_desc' => '英→日・日→英・リスニングをランダム出題。瞬発力と反応速度を鍛えます。',
        'listening' => 'リスニング',
        'listening_desc' => '音声から意味を選ぶ問題のみを出題し、聞き取り力と瞬発力を集中的に鍛えます。',
        'sentence_cloze' => '例文に合う単語を選ぶ',
        'sentence_cloze_desc' => '例文の文脈から空欄に当てはまる単語を選び、実践的な語法と理解力を試します。',
        'spelling' => 'スペリング',
        'spelling_desc' => '日本語の意味と品詞をもとにスペルを入力し、記憶の定着を強化します。',
    ],
    'start_button' => 'カスタムクイズを開始',
    'top_bar' => [
        'leave' => 'クイズを終了',
        'session_badge' => 'カスタムクイズ · スタンダード',
        'session_badge_listening' => 'カスタムクイズ · リスニング',
        'session_badge_sentence_cloze' => 'カスタムクイズ · 例文穴埋め',
        'session_badge_spelling' => 'カスタムクイズ · スペリング',
        'leave_dialog' => [
            'title' => 'クイズを途中で終了しますか？',
            'description' => '今終了すると、今回のカスタムクイズの回答進捗は保存されません。',
            'cancel' => 'クイズを続ける',
            'confirm' => '終了する',
        ],
    ],
    'result' => [
        'title' => 'カスタムクイズ完了！',
        'subtitle' => '定期的なセルフチェックが長期記憶の定着をさらに強固にします。',
        'time_spent' => '所要時間',
        'score_stat' => ':correct / :total 問',
        'btn_retry' => 'もう一度挑戦',
        'btn_settings' => 'クイズ設定を変更',
        'btn_levels' => '単語レベルへ',
        'all_correct' => '素晴らしい！全問正解、パーフェクトです！',
        'mistakes_title' => '今回間違えた単語の振り返り (:count)',
        'mistakes_subtitle' => '発音ボタンをクリックすると単語と例文をもう一度聞き直せます',
    ],
];
