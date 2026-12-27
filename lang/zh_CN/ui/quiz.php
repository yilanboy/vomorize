<?php

declare(strict_types=1);

return [
    'stage_badge' => 'Stage :stage 复习测验',
    'self_test_badge' => '自我复习测验',
    'top_bar' => [
        'cant_listen' => '现在不方便听',
        'listening_disabled' => '听力已关闭（本次测验生效）',
    ],
    'disable_listening_dialog' => [
        'title' => '现在不方便测验听力？',
        'desc' => '关闭后，后续的听力题目将自动转换为文字测验题型，且在本次测验期间不再自动播放语音。',
        'cancel' => '继续听力',
        'confirm' => '确认关闭',
    ],
    'question_types' => [
        'word_to_definition' => '看单词选释义',
        'definition_to_word' => '看释义选单词',
        'audio_to_definition' => '听发音选释义',
        'sentence_cloze' => '看例句选词',
    ],
    'spelling' => [
        'badge' => '拼写测验',
        'play_audio_hint' => '播放读音',
        'touch_hint' => '点击字母填入空格，点击已填字母可退回',
        'backspace' => '退格',
        'clear' => '清除',
        'correct_answer' => '正确拼写',
        'correct_banner' => '拼写正确！',
    ],
    'audio_prompt' => [
        'play_hint' => '点击播放发音',
        'playing' => '正在播放发音...',
    ],
    'footer' => [
        'aria_label' => '测验操作栏',
        'next' => '下一题',
        'view_results' => '查看结果',
    ],
    'result' => [
        'title_passed' => '恭喜通关！Stage 1 学习达成',
        'title_passed_stage' => '恭喜通关！Stage :stage 复习达成',
        'title_mastered' => '恭喜达成永久记忆！已完成所有阶段',
        'title_self_test' => '自我复习测验完成！',
        'title_failed' => '测验未达标准，请再接再厉',
        'pass_threshold_score' => '（及格标准 :score 分）',
        'self_test_subtitle' => '（自我测验不影响已完成进度）',
        'cooldown_notice' => '已启动 SRS 间隔记忆！:cooldown 冷却完毕后将自动开放 Stage 2 复习。',
        'cooldown_notice_stage' => '已推进至 Stage :stage！:cooldown 冷却完毕后将自动开放 Stage :next_stage 复习。',
        'mastered_notice' => '恭喜通过第 :stage 阶段终极验收！此分组已正式标记为“已经完成”，您可随时回来自我测验。',
        'self_test_notice' => '此分组已完成所有阶段，本次自我测验不影响完成状态，您可随时再次练习。',
        'failed_notice' => 'Stage 1 需达 :threshold 分方能启动 SRS 间隔调度。建议针对错误单词加强记忆后再次挑战！',
        'failed_notice_stage' => 'Stage :stage 需达 :threshold 分方能推进进度。您的阶段进度维持不变，请检讨错误单词，:cooldown 冷却完毕后即可重新挑战！',
        'mistakes_title' => '本次错误单词回顾 (:count)',
        'all_correct' => '太棒了！:count 题全部答对，表现完美！',
        'btn_retry' => '重新挑战 Stage 1',
        'btn_retry_stage' => '重新挑战 Stage :stage',
        'btn_next_ready_group' => '继续测验：:group',
        'btn_next_ready' => '继续测验下一组待复习',
        'next_ready_remaining' => '还有 :count 组待复习',
        'btn_done_group' => '浏览单词：:group',
        'btn_done' => '浏览分组单词',
        'btn_dashboard' => '前往学习总览',
        'btn_back_level' => '返回等级列表',
    ],
];
