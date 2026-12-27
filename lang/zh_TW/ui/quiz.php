<?php

declare(strict_types=1);

return [
    'stage_badge' => 'Stage :stage 複習測驗',
    'self_test_badge' => '自我複習測驗',
    'top_bar' => [
        'cant_listen' => '現在不方便聽',
        'listening_disabled' => '聽力已關閉（本次測驗生效）',
    ],
    'disable_listening_dialog' => [
        'title' => '現在不方便測驗聽力？',
        'desc' => '關閉後，往後的聽力題目將自動轉換為文字測驗題型，且在本次測驗期間不再自動播放語音。',
        'cancel' => '繼續聽力',
        'confirm' => '確認關閉',
    ],
    'question_types' => [
        'word_to_definition' => '看單字選釋義',
        'definition_to_word' => '看釋義選單字',
        'audio_to_definition' => '聽發音選釋義',
        'sentence_cloze' => '看例句選字',
    ],
    'spelling' => [
        'badge' => '拼音測驗',
        'play_audio_hint' => '播放讀音',
        'touch_hint' => '點選字母填入空格，點選已填字母可退回',
        'backspace' => '退格',
        'clear' => '清除',
        'correct_answer' => '正確拼寫',
        'correct_banner' => '拼寫正確！',
    ],
    'audio_prompt' => [
        'play_hint' => '點擊播放發音',
        'playing' => '正在播放發音...',
    ],
    'footer' => [
        'aria_label' => '測驗操作列',
        'next' => '下一題',
        'view_results' => '查看結果',
    ],
    'result' => [
        'title_passed' => '恭喜通關！Stage 1 學習達成',
        'title_passed_stage' => '恭喜通關！Stage :stage 複習達成',
        'title_mastered' => '恭喜達成永久記憶！已完成所有階段',
        'title_self_test' => '自我複習測驗完成！',
        'title_failed' => '測驗未達標準，請再接再厲',
        'pass_threshold_score' => '（及格標準 :score 分）',
        'self_test_subtitle' => '（自我測驗不影響已完成進度）',
        'cooldown_notice' => '已啟動 SRS 間隔記憶！:cooldown 冷卻完畢後將自動開放 Stage 2 複習。',
        'cooldown_notice_stage' => '已推進至 Stage :stage！:cooldown 冷卻完畢後將自動開放 Stage :next_stage 複習。',
        'mastered_notice' => '恭喜通過第 :stage 階段終極驗收！此群組已正式標記為「已經完成」，您可隨時回來自我測驗。',
        'self_test_notice' => '此群組已完成所有階段，本次自我測驗不影響完成狀態，您可隨時再次練習。',
        'failed_notice' => 'Stage 1 需達 :threshold 分方能啟動 SRS 間隔排程。建議針對錯誤單字加強記憶後再次挑戰！',
        'failed_notice_stage' => 'Stage :stage 需達 :threshold 分方能推進進度。您的階段進度維持不變，請檢討錯誤單字，:cooldown 冷卻完畢後即可重新挑戰！',
        'mistakes_title' => '本次錯誤單字回顧 (:count)',
        'all_correct' => '太棒了！:count 題全部答對，表現完美！',
        'btn_retry' => '重新挑戰 Stage 1',
        'btn_retry_stage' => '重新挑戰 Stage :stage',
        'btn_next_ready_group' => '繼續測驗：:group',
        'btn_next_ready' => '繼續測驗下一組待複習',
        'next_ready_remaining' => '還有 :count 組待複習',
        'btn_done_group' => '瀏覽單字：:group',
        'btn_done' => '瀏覽群組單字',
        'btn_dashboard' => '前往學習總覽',
        'btn_back_level' => '返回等級列表',
    ],
];
