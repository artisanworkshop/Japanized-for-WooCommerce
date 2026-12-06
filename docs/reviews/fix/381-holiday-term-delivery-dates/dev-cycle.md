# dev-cycle 状態: fix/381-holiday-term-delivery-dates
- CI: あり
- 記録: docs/reviews/fix/381-holiday-term-delivery-dates/
- タスク: issue #381 『祝日期間』を先の日付にも効かせる（出荷日が休暇に入る配達日を一覧から外す）
- 開始: 2026-12-06
- 引数: auto-commit
- PR: #390 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/390
- 現在のステップ: 8(完了)
- Copilot: 依頼 2 回 / 収束（G2 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## 決定事項（2026-12-06、計画承認時）
- 休暇のルール: B（出荷日 = 配達日 − 配達予約可能開始日、未出荷曜日ならその前の出荷する日。出荷日が休暇に入る配達日を外す）
- 一覧の最後の日は変えない（外した分だけ選択肢が減る）
- screenshot-2 はこの PR では撮らない（#372 と合わせてタグ前に別 PR）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-06 | 1 | 計画承認（ルール B・最後の日は固定・スクショは別 PR） |
| 2026-12-06 | 2 | ブランチ作成（upstream/main 16298484） |
| 2026-12-06 | 2 | 新テスト 15 件中 7 件が修正前のコードで落ちることを確認（全曜日未出荷の 1 件は旧コードが無限ループするため除外して実行） |
| 2026-12-06 | 2 | 実装コミット 3 件: f81c26a5（計算）、5ea59c02（説明文・翻訳）、6d124622（KB・docs）。composer lint / テストファイルの phpcs / lint-js（既存の 4 件のみ）/ 翻訳ファイルのテスト green |
| 2026-12-06 | 2 | 見た目: 配送方法設定タブを Playwright で撮影（dev サイト、ja）。説明文 2 つが見出しの下に日本語で出ることを確認。wp-visual-diff は対象外（管理画面の文言のみ） |
| 2026-12-06 | 2 | composer test-local 1377 件 green。E2E（wp-env tests サイト）checkout-blocks / checkout-classic 10 件 green |
| 2026-12-06 | 3 | review-loop R1（自己 + 独立サブエージェント）: Critical/High なし、Medium 4（R1-1〜R1-4）+ Low 1（R1-5）を修正 → 4ca48f31・dcde3806。backlog に R1-X1〜X3・R1-L1〜L2、#371 R1-X3・R1-L2 を解消済みに。ミューテーション 11 件 CAUGHT、composer test-local 1383 件 green |
| 2026-12-06 | 3 | review-loop R2: APPROVE（R1 指摘すべて解消、新規 Critical/High なし）。R2-1 Low（説明文の言い回し）は未リリースの msgid なので修正 → eab0b1f5 |
| 2026-12-06 17:14 | 4 | upstream へ初回 push（87c0cab6、T=2026-12-06T08:14:42Z）、PR #390 作成（milestone Version 3.4.1） |
| 2026-12-06 17:23 | 6 | G1: CI green → Codex（@codex review）・Copilot に依頼、両方応答 |
| 2026-12-06 17:25 | 7 | G1: Codex 指摘なし → 収束。Copilot G1-1 は誤検知で保留（コードはルール B どおり）、誤読のもとの言い回しを 890e24fe で修正して push |
| 2026-12-06 17:38 | 7 | G2: CI green → Copilot に依頼、新規 0 件・Approval recommended → 収束 |
| 2026-12-06 17:40 | 8 | E2E 再実行 10 件 green（fdc58d79）、最終報告 |
