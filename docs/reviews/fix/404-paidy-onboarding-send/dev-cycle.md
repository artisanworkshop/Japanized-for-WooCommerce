# dev-cycle 状態: fix/404-paidy-onboarding-send
- CI: あり（testing.yml）
- 記録: docs/reviews/fix/404-paidy-onboarding-send/
- タスク: #404 Paidy らくらく設定の申し込みが送られない不具合の修正と、止まっているストアの救済（3.4.3）
- 開始: 2026-12-13
- PR: 未作成
- 現在のステップ: 4（push と PR 作成）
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
| 2026-12-13 19:05 | 2 | advisor の指摘に対応（ユーザー承認 2 件）: 通知・ボタン・閉じる操作は manage_woocommerce と manage_options の両方が要る（保存先 /wp/v2/settings が manage_options）。cron が予約から 1 時間動かなければ failed の通知を出す。読み直しと 1 時間を過ぎた sending のテストを追加。PHPUnit 1523 件 green。KB 原稿 09-paidy.md に送信失敗時の表示を追記（サイトへの反映はリリース後） |
| 2026-12-13 21:40 | 3 | review-loop R1: CHANGES REQUESTED（Medium 7 件: ステージングの複製、Paygent、WooCommerce 無効、未完成の申し込み、管理画面ごとのオプション読み込み、テスト 2 件）。7e116590 で修正、Low 4 件・対象外 3 件を backlog へ |
| 2026-12-13 22:30 | 3 | review-loop R2: APPROVE（R1 の 7 件はミューテーションで解消を実測。新規 Medium 2 件〔必須項目がフォームより厳しい、cron で判定が分かれたストアが通知なしで止まる〕と Low 2 件を cca75243 で修正、Low 2 件を backlog へ）。PHPUnit 1538 件、lint green |
