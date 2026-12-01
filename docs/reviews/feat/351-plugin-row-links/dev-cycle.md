# dev-cycle 状態: feat/351-plugin-row-links
- CI: あり
- 記録: docs/reviews/feat/351-plugin-row-links/
- タスク: #351 T4 リンクの整理（プラグイン一覧の行リンク・UTM の統一・readme）
- 開始: 2026-11-30
- 運用: auto-commit
- PR: #358 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/358
- 現在のステップ: 完了（PR #358 マージ済み）
- Copilot: 依頼 1 回（UI から手動） / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## ユーザー決定
- PRO 版の条件 = Pro 無効・`get_user_locale()` が `ja`・hide オフ + `manage_woocommerce`（7 日待ちなし）
- 「ドキュメント」を足す: https://artisanworkshop.github.io/Japanized-for-WooCommerce/（UTM なし）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-30 | 1 | 計画承認 |
| 2026-11-30 | 2 | 実装コミット 3 件（b634863 UTM、50e4b39 行リンク、6312d72 readme）。composer lint / test-local 1267 件 / E2E admin-settings 5 件 green。ガード 7 種を外すとテストが落ちることを確認。wp-env で WooCommerce 無しの行リンク（ドキュメント・サポートのみ、fatal なし）を確認。見た目の確認は対象外（管理画面のリンクのみ） |
| 2026-11-30 | 3 | review-loop R1: Critical/High なし、Medium 2 件修正（f43a957 readme、ee046d6 テスト）、Low 2 件・対象外 1 件を backlog。R2: APPROVE（R1 指摘すべて解消、ミューテーションで確認）、Low 1 件（R2-1）を backlog |
| 2026-11-30 21:57 | 4 | upstream へ push（c4f88ee、T=2026-11-30T12:56:42Z）、PR #358 作成 |
| 2026-11-30 22:05 | 6 | CI green の後に依頼。Codex は指摘なし。Copilot の依頼はスクリプトの 2 方法とも登録されず、ユーザーが UI から依頼 |
| 2026-12-01 14:30 | 7 | G1: Copilot「🟢 Approval recommended」指摘なし → 両 bot 収束 |
| 2026-12-01 14:33 | 8 | PR #358 マージ（2fc558b）。G1.md・final-report.md はマージ後に main へ直接コミット |
