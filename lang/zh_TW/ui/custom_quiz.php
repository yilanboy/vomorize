<?php

declare(strict_types=1);

return [
    'title' => '自訂測驗',
    'subtitle' => '針對過去已通過第一階段的單字進行跨群組綜合抽測，鞏固長期記憶。',
    'unlocked_stat' => '已解鎖題庫：:words 個單字（共 :groups 個群組）',
    'empty_state' => [
        'title' => '尚未解鎖自訂測驗',
        'description' => '自訂測驗會從您已通過第一階段（Stage 1）測驗的單字中隨機出題。只要先完成任意 1 個群組（10 個單字），即可開啟自訂測驗。',
        'action' => '前往單字等級開始學習',
        'guest_hint' => '免註冊即可體驗 · 學習進度自動安全保存於本機',
    ],
    'select_count_label' => '選擇測驗題數',
    'count_options' => [
        10 => '10 題',
        20 => '20 題',
        30 => '30 題',
        50 => '50 題',
        100 => '100 題',
    ],
    'requires_unlock' => '還差 :diff 題解鎖',
    'select_mode_label' => '測驗題型模式',
    'modes' => [
        'standard' => '一般',
        'standard_desc' => '看字選義、看義選字、聽音選義隨機混合，快速反應秒答。',
        'listening' => '聽力',
        'listening_desc' => '只出聽發音選釋義題型，專注強化聽覺辨識與即時反應。',
        'sentence_cloze' => '看例句選出正確的單字',
        'sentence_cloze_desc' => '看例句上下文語境挖空選單字，檢驗真實搭配與理解。',
        'spelling' => '拼音',
        'spelling_desc' => '顯示中文意思與詞性，輸入缺字部分，突破提筆忘字瓶頸。',
    ],
    'start_button' => '開始自訂測驗',
    'top_bar' => [
        'leave' => '離開測驗',
        'session_badge' => '自訂測驗 · 一般模式',
        'session_badge_listening' => '自訂測驗 · 聽力模式',
        'session_badge_sentence_cloze' => '自訂測驗 · 例句填空模式',
        'session_badge_spelling' => '自訂測驗 · 拼音模式',
        'leave_dialog' => [
            'title' => '確定要中途離開測驗嗎？',
            'description' => '若現在離開，本次自訂測驗的作答進度將不會被保存。',
            'cancel' => '繼續測驗',
            'confirm' => '確認離開',
        ],
    ],
    'result' => [
        'title' => '自訂測驗完成！',
        'subtitle' => '持續自我抽測能有效鞏固長期記憶痕跡。',
        'time_spent' => '作答時間',
        'score_stat' => ':correct / :total 題',
        'btn_retry' => '再測驗一次',
        'btn_settings' => '調整測驗設定',
        'btn_levels' => '前往單字等級',
        'all_correct' => '太棒了！所有題目全部答對，表現完美！',
        'mistakes_title' => '本次錯誤單字回顧 (:count)',
        'mistakes_subtitle' => '點擊發音按鈕可重聽單字與語境例句，強化記憶連結',
    ],
];
