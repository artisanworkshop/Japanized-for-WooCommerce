# dev-cycle 状態: fix/404-paidy-onboarding-send
- CI: あり（testing.yml）
- 記録: docs/reviews/fix/404-paidy-onboarding-send/
- タスク: #404 Paidy らくらく設定の申し込みが送られない不具合の修正と、止まっているストアの救済（3.4.3）
- 開始: 2026-12-13
- PR: 未作成
- 現在のステップ: 3（review-loop）
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束（upstream ブランチ + --request-codex）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-13 16:05 | 1 | 計画承認（自動再送は site_hash の無いストアだけ。hash ありは通知とボタン） |
| 2026-12-13 16:10 | 2 | ブランチ作成（upstream/main 0f8975ad から） |
| 2026-12-13 18:20 | 2 | 実装完了。計画外の変更 1 件（ユーザー承認）: 申込設定の REST スキーマで representativeDateOfBirth の型 'date' を 'string' に（WordPress に無い型で、保存のたびに _doing_it_wrong が出ていた） |
| 2026-12-13 18:20 | 2 | 品質チェック green: composer lint、PHPUnit 1520 件、wp-scripts build。送信フックの条件を戻すと新テスト 9 件、失敗時の step 1 を外すと 4 件が失敗することを確認 |
| 2026-12-13 18:20 | 2 | E2E admin-paidy-wizard-apply.spec.ts 3 件 green（HEAD のビルドでは 3 件とも失敗）。tests サイトで仲介サーバーのモック（mu-plugin、コミットしない）を置き、自動送信・失敗・hash ありの通知とボタン・らくらく設定からの送信を確認し、元の状態に戻した |
