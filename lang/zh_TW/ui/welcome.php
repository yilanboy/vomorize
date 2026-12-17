<?php

declare(strict_types=1);

return [
    'hero' => [
        'title' => '記住日常英文單字，不再背了就忘',
        'subtitle' => '在遺忘臨界點精準提醒複習，涵蓋日常核心與多元主題單字庫，免註冊就能立即開始。',
        'start_learning' => '開始背單字吧',
        'workbench_label' => '單字練習互動工作台',
        'modes' => [
            'intro' => '單字預習',
            'cloze' => '例句填空',
            'spelling' => '拼音測驗',
        ],
        'retry' => '重新試答',
    ],
    'srs' => [
        'title' => '在快要忘記的那一刻複習',
        'subtitle' => '依據艾賓浩斯遺忘曲線，人會在短時間內快速遺忘新單字。Vomorize 透過 :stages 階段間隔演算法，在記憶即將衰退前喚醒大腦，把複習時間花在最關鍵的臨界點。',
        'pace_title' => '建議學習節奏：每週新開 3–5 組（30–50 字）',
        'pace_desc' => '每天約 10 分鐘即可穩定完成 :total_days 天 :stages 階段複習，避免後續待複習堆積。',
        'chart_aria' => '傳統死記硬背與 Vomorize :stages 階段間隔複習的記憶保留率對比曲線',
        'legend_srs' => 'Vomorize 間隔複習',
        'legend_cramming' => '傳統死記硬背',
        'cramming_summary' => '30 天後僅剩約 14%',
        'srs_summary' => '完成 :stages 階段達 96% 以上保留率',
        'stage_label' => '第 :stage 階段',
        'retention_label' => '預估保留率',
        'stages' => [
            1 => [
                'time' => ':days 天後',
                'title' => '睡眠鞏固喚醒',
                'desc' => '通過首輪測驗並歷經完整睡眠後，於 :hours 小時再次提取，鎖住初期記憶痕跡。',
                'retention' => '94%',
            ],
            2 => [
                'time' => ':days 天後',
                'title' => '跨越遺忘陡坡',
                'desc' => '相隔 :days 天主動回想，擺脫短期暫存殘影，將單字推向中期記憶穩固。',
                'retention' => '95%',
            ],
            3 => [
                'time' => ':days 天後',
                'title' => '跨距直覺強化',
                'desc' => '間隔 :days 天結合聽力與釋義互測，建立快速且不經翻譯的直覺反應。',
                'retention' => '96%',
            ],
            4 => [
                'time' => ':days 天後',
                'title' => '跨週長距提取',
                'desc' => '刻意拉長 :days 天冷卻，透過提取難度深化長期神經連結。',
                'retention' => '96%',
            ],
            5 => [
                'time' => ':days 天後',
                'title' => '雙週長期檢定',
                'desc' => '相隔 :days 天後驗證單字留存度，確認真正跨越長期記憶門檻。',
                'retention' => '97%',
            ],
            6 => [
                'time' => '永久精通',
                'title' => '內化為長期詞彙',
                'desc' => '歷經 :total_days 天間隔淬鍊並以 :score 分以上通過第 :stage 階段，正式納入永久詞彙庫。',
                'retention' => '98%',
            ],
        ],
    ],
    'features' => [
        'title' => '把零碎時間變成紮實詞彙量',
        'subtitle' => '沒有干擾廣告與繁雜選單，打開頁面就能直接進入專注練習。',
        'srs_title' => '只在遺忘前提醒，省去重複浪費',
        'srs_desc' => '依循 :stages 階段科學間隔自動排程，把時間專注在真正需要複習的單字群組。',
        'guest_title' => '免註冊立即開始，跨裝置自動同步',
        'guest_desc' => '進度即時保存在本機資料庫，登入帳號後自動合併雲端紀錄，手機與電腦無縫銜接。',
        'quiz_title' => '多元題型實戰檢驗，杜絕猜題錯覺',
        'quiz_desc' => '結合看字選義、聽音選義、例句填空與積木拼寫，作答前隱藏詞性確保真正記住。',
        'mobile_title' => '單手順暢操作，日夜主題清晰耐看',
        'mobile_desc' => '為通勤與碎片時間設計的操作動線，搭配原生淺色與深色模式，長時間閱讀不刺眼。',
    ],
    'levels' => [
        'title' => '循序漸進的單字分級與主題詞庫',
        'subtitle' => '以每組 :words 個單字為輕量單元，從日常核心分級到多元主題字庫，讓每次練習都富有節奏。',
        'level_label' => '等級 :id',
        'words_count' => ':count 字',
        'groups_count' => ':count 組',
        'explore_level' => '開始練習',
        'browse_all_title' => '探索完整單字等級、主題詞庫與個人學習進度',
        'browse_all_action' => '前往等級列表',
    ],
    'cta' => [
        'title' => '今天花十分鐘，開始第一組單字',
        'subtitle' => '免註冊、無廣告、進度自動保存在本機，打開就能直接練習。',
        'start_now' => '開始背第一個單字',
    ],
];
