# dev-cycle 状態: fix/379-law-field-help
- CI: あり
- 記録: docs/reviews/fix/379-law-field-help/
- タスク: issue #379 特定商取引法タブの複数行の 8 欄に「書く内容＋記入例」の説明文（help）を付け、タブの幅を E2E で固定する（幅そのものは #392 で解決済み）
- 開始: 2026-12-14
- PR: #414 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/414
- 現在のステップ: 8（完了。最終報告済み）
- Copilot: 依頼 1 回 / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）
- 確認ゲート: auto-commit（Step 7 の確認ゲートを飛ばす）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-14 | 0 | 幅は #392（3.4.2）で解決済みと確認（screenshot-4 で 1 行の欄 400px、複数行の欄は行いっぱい）。wp-env 稼働中 |
| 2026-12-14 | 1 | ユーザー決定: 記入例は help のみ（プレースホルダーなし）、対象は複数行の 8 欄。文言は消費者庁ガイド（mailorder/、advertising.html）の表示事項に沿わせる。計画承認 |
| 2026-12-14 | 2 | ブランチ作成（upstream/main 7cef435c から）。main のままの `npx wp-scripts build` はコミット済みの成果物と一致 |
| 2026-12-14 | 2 | 実装: 8 欄に help（英語 msgid、訳は .po）、ビルド、po-add-entry.py で .pot/.po/.mo に 8 件（.mo は新しい 8 件だけの差）、make-json は settings の JSON だけ（8 キー追加、ほかは同一）。住所の例の `1-1-1` が `@wordpress/i18n-hyphenated-range` に当たるので、理由付きで help の行だけ除外（ほかの lint-js エラー 3 件は main と同じ） |
| 2026-12-14 | 2 | E2E: help 8 件（accessible description）、幅 2 本（1 行の欄 6 つ = 行いっぱいの control と 400px の input、複数行の欄 8 つ = 行いっぱい）。2 spec 17 件 green。ミューテーション: help を 1 つ外す → help のテストだけ落ちる（Special conditions が ""）/ built CSS の `width:100%` を外す → 幅 2 本とも落ちる（1 行の欄は #379 と同じ 172px）/ `max-width:400px` を外す → 1 行の欄のテストが 1006px で落ちる。いずれも戻してビルドが一致。1 回目のミューテーションはログインの待ちで落ちた（環境の揺れ）ので取り直した |
| 2026-12-14 | 2 | screenshot-4 撮り直し（tests サイト、管理者の言語 ja → 撮影後に削除、Chromium ja-JP、2 倍、1440 幅、`.jp4wc-settings-container`、設定の GET を差し替え・POST は中止、おすすめの枠なし、storeCurrency JPY）。値は記入例と重ならないよう変え、商品以外の費用は金額のあるものだけ。2476×4184（旧 2476×3768）。KB 10・docs/law.md に 1 文ずつ |
| 2026-12-14 | 3 | review-loop R1 APPROVE（Critical/High/Medium なし、修正なし。独立サブエージェントの敵対的レビューと突き合わせ）。Low 4 件（R1-L1〜L4）を backlog へ、範囲外 R1-X1〜X4。記録 07fea033 |
| 2026-12-14 | 4 | push（upstream、HEAD 07fea033、T=2026-12-14T12:35:38Z）、PR #414 作成（milestone Version 3.5.0） |
| 2026-12-14 | 5 | CI green（Testing run 49287647562、5 ジョブ） |
| 2026-12-14 | 7 | G1: Copilot 0 件（2 本とも Approval recommended、本文の指摘なし）・Codex 0 件（Didn't find any major issues）→ 両 bot 収束 |
| 2026-12-14 | 8 | 最終報告（final-report.md）。G1 の記録 ca8ad661、サマリコメント投稿済み |
| 2026-12-14 | fix | ユーザーの指示で R1-L3（支払い方法の訳、3d83abe0。.mo / JSON は 1 件だけの差、screenshot-4 撮り直しで差はその 1 行だけ）と R1-L1（文書とテスト名、ae409d16）を修正。composer lint・PHPUnit 1,576 件・E2E admin-law-settings 9 件 green。撮影の 1 回目はログイン後のダッシュボードの load 待ちで時間切れ（サイトは wp-env で正常）、待ちを commit に変えて撮り直した。bot への再依頼なし |
