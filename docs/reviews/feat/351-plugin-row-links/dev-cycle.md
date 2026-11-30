# dev-cycle 状態: feat/351-plugin-row-links
- CI: あり
- 記録: docs/reviews/feat/351-plugin-row-links/
- タスク: #351 T4 リンクの整理（プラグイン一覧の行リンク・UTM の統一・readme）
- 開始: 2026-11-30
- 運用: auto-commit
- PR: 未作成
- 現在のステップ: 4（push・PR 作成）
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ユーザー決定
- PRO 版の条件 = Pro 無効・`get_user_locale()` が `ja`・hide オフ + `manage_woocommerce`（7 日待ちなし）
- 「ドキュメント」を足す: https://artisanworkshop.github.io/Japanized-for-WooCommerce/（UTM なし）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-30 | 1 | 計画承認 |
| 2026-11-30 | 2 | 実装コミット 3 件（b634863 UTM、50e4b39 行リンク、6312d72 readme）。composer lint / test-local 1267 件 / E2E admin-settings 5 件 green。ガード 7 種を外すとテストが落ちることを確認。wp-env で WooCommerce 無しの行リンク（ドキュメント・サポートのみ、fatal なし）を確認。見た目の確認は対象外（管理画面のリンクのみ） |
| 2026-11-30 | 3 | review-loop R1: Critical/High なし、Medium 2 件修正（f43a957 readme、ee046d6 テスト）、Low 2 件・対象外 1 件を backlog。R2: APPROVE（R1 指摘すべて解消、ミューテーションで確認）、Low 1 件（R2-1）を backlog |
