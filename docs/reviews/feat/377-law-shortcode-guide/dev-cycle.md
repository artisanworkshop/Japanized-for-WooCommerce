# dev-cycle 状態: feat/377-law-shortcode-guide
- CI: あり
- 記録: docs/reviews/feat/377-law-shortcode-guide/
- タスク: issue #377 『特定商取引法』タブにショートコード [jp4wc_law] と使い方の案内（コピーボタン、使える HTML の 1 文、消費者庁ガイドへのリンク）を出し、readme FAQ・docs・KB に書く
- 開始: 2026-12-15
- PR: 未作成
- 現在のステップ: 3（review-loop）
- オプション: auto-commit（Step 7 の確認ゲートを飛ばす）
- Copilot: 依頼 0 回
- Codex: 依頼 0 回

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-15 | 1 | 計画承認。ユーザーの決定: コピーボタンを付ける（useCopyToClipboard）、使える HTML タグを 1 文で書く |
| 2026-12-15 | 2 | ブランチ作成（upstream/main 7c99a5f1 から --no-track）。main のままのビルドがコミット済みの成果物と一致 |
| 2026-12-15 | 2 | 実装 a9974c16（タブの先頭に案内: 説明、`[jp4wc_law]` + コピーボタン〔useCopyToClipboard、speak〕、使える HTML の 1 文、消費者庁ガイドへの ExternalLink。asset に wp-a11y・wp-compose）、i18n 5 件（po-add-entry、.mo は各 1 件だけの差、make-json は settings の JSON に 5 キー追加だけ）。lint-js の新しい行にエラーなし（既存 3 件は main と同じ）、lint-style も新しい行にエラーなし |
| 2026-12-15 | 2 | テスト 48398448: PHPUnit 1 本（タブが名前を出すタグが残り、他のタグは文字だけ残る）、E2E 2 本（コード表示・コピー・ボタン表示 / HTML の文・リンクの href と target）。E2E 19 件 green。ミューテーション 3 件（ref を外す → 表示で落ちる / 別の文字をコピー → クリップボードで落ちる / URL を変える → href で落ちる）、戻してビルドが一致 |
| 2026-12-15 | 2 | 文書 4a6cab9b: readme FAQ 1 問 + Screenshots 4 の説明、docs/law.md（タグの一覧の誤りを直す、改行）、KB 10 に 1 文、faq/law-shortcode.md（order 5）。screenshot-4 撮り直し（tests サイト、admin の locale ja → 撮影後に削除、ja-JP、2 倍、1440 幅、設定 GET を差し替え・POST 中止、おすすめの枠なし。storeCurrency は一般設定タブだけが読むので差し替えなし）。旧画像と比べ、上 514 行と下（288px ずらし）が一致し、差は挿入した案内のブロックだけ。composer lint green、PHPUnit 1,577 件 green |
