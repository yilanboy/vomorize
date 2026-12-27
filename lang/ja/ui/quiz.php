<?php

declare(strict_types=1);

return [
    'stage_badge' => 'Stage :stage 復習テスト',
    'self_test_badge' => 'セルフ復習テスト',
    'top_bar' => [
        'cant_listen' => '今は音を聞けない',
        'listening_disabled' => 'リスニング OFF（今回のテストのみ）',
    ],
    'disable_listening_dialog' => [
        'title' => '今は音声テストが難しいですか？',
        'desc' => 'オフにすると、以降のリスニング問題はテキスト形式に自動変換され、今回のテスト中は音声が自動再生されなくなります。',
        'cancel' => '音声ありで続ける',
        'confirm' => '音声をオフにする',
    ],
    'question_types' => [
        'word_to_definition' => '単語から意味を選ぶ',
        'definition_to_word' => '意味から単語を選ぶ',
        'audio_to_definition' => '音声から意味を選ぶ',
        'sentence_cloze' => '例文に合う単語を選ぶ',
    ],
    'spelling' => [
        'badge' => 'スペリングテスト',
        'play_audio_hint' => '発音を再生',
        'touch_hint' => '文字をタップして空欄に入力、入力済みの文字をタップで戻せます',
        'backspace' => '1文字削除',
        'clear' => 'クリア',
        'correct_answer' => '正しいスペル',
        'correct_banner' => 'スペル正解！',
    ],
    'audio_prompt' => [
        'play_hint' => 'タップして発音を再生',
        'playing' => '発音を再生中...',
    ],
    'footer' => [
        'aria_label' => 'テスト操作バー',
        'next' => '次の問題',
        'view_results' => '結果を見る',
    ],
    'result' => [
        'title_passed' => '合格おめでとうございます！Stage 1 クリア',
        'title_passed_stage' => '合格おめでとうございます！Stage :stage 復習達成',
        'title_mastered' => '完全習得達成！全ステージをクリアしました',
        'title_self_test' => 'セルフ復習テスト完了！',
        'title_failed' => '合格ラインに届きませんでした。もう一度挑戦しましょう',
        'pass_threshold_score' => '（合格ライン :score 点）',
        'self_test_subtitle' => '（セルフテストは完了済みの進捗に影響しません）',
        'cooldown_notice' => 'SRS 間隔記憶がスタートしました！:cooldown のクールダウン完了後、Stage 2 の復習が自動的に解放されます。',
        'cooldown_notice_stage' => 'Stage :stage へ進みました！:cooldown のクールダウン完了後、Stage :next_stage の復習が自動的に解放されます。',
        'mastered_notice' => '第:stageステージの最終確認に合格しました！このグループは「完了済み」となり、いつでもセルフテストで復習できます。',
        'self_test_notice' => 'このグループは全ステージ完了済みです。セルフテストの結果は完了状態に影響しないため、何度でも練習できます。',
        'failed_notice' => 'Stage 1 は :threshold 点以上で SRS スケジュールが開始されます。間違えた単語を復習して再挑戦しましょう！',
        'failed_notice_stage' => 'Stage :stage は :threshold 点以上で次の段階に進みます。現在のステージは維持されます。間違えた単語を復習し、:cooldown のクールダウン完了後に再挑戦しましょう！',
        'mistakes_title' => '今回間違えた単語の振り返り (:count)',
        'all_correct' => '素晴らしい！全:count問正解、パーフェクトです！',
        'btn_retry' => 'Stage 1 に再挑戦',
        'btn_retry_stage' => 'Stage :stage に再挑戦',
        'btn_next_ready_group' => '次の復習へ：:group',
        'btn_next_ready' => '次の復習グループへ進む',
        'next_ready_remaining' => '残り :count グループ',
        'btn_done_group' => '単語を見る：:group',
        'btn_done' => 'グループの単語を見る',
        'btn_dashboard' => '学習ダッシュボードへ',
        'btn_back_level' => 'レベル一覧へ戻る',
    ],
];
