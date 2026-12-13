# dev-cycle 状態: fix/404-paidy-onboarding-send
- CI: あり（testing.yml）
- 記録: docs/reviews/fix/404-paidy-onboarding-send/
- タスク: #404 Paidy らくらく設定の申し込みが送られない不具合の修正と、止まっているストアの救済（3.4.3）
- 開始: 2026-12-13
- PR: #406 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406
- 現在のステップ: 完了（最終報告 final-report.md。マージ待ち）
- Copilot: 依頼 3 回 / 上限（G3 でも新規 2 件、修正済み）
- Codex: 依頼 1 回 / 収束（G1 で指摘なし）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-13 16:05 | 1 | 計画承認（自動再送は site_hash の無いストアだけ。hash ありは通知とボタン） |
| 2026-12-13 16:10 | 2 | ブランチ作成（upstream/main 0f8975ad から） |
| 2026-12-13 16:38 | 2 | 実装完了。計画外の変更 1 件（ユーザー承認）: 申込設定の REST スキーマで representativeDateOfBirth の型 'date' を 'string' に（WordPress に無い型で、保存のたびに _doing_it_wrong が出ていた） |
| 2026-12-13 16:38 | 2 | 品質チェック green: composer lint、PHPUnit 1520 件、wp-scripts build。送信フックの条件を戻すと新テスト 9 件、失敗時の step 1 を外すと 4 件が失敗することを確認 |
| 2026-12-13 16:38 | 2 | E2E admin-paidy-wizard-apply.spec.ts 3 件 green（HEAD のビルドでは 3 件とも失敗）。tests サイトで仲介サーバーのモック（mu-plugin、コミットしない）を置き、自動送信・失敗・hash ありの通知とボタン・らくらく設定からの送信を確認し、元の状態に戻した |
| 2026-12-13 16:55 | 2 | advisor の指摘に対応（ユーザー承認 2 件）: 通知・ボタン・閉じる操作は manage_woocommerce と manage_options の両方が要る（保存先 /wp/v2/settings が manage_options）。cron が予約から 1 時間動かなければ failed の通知を出す。読み直しと 1 時間を過ぎた sending のテストを追加。PHPUnit 1523 件 green。KB 原稿 09-paidy.md に送信失敗時の表示を追記（サイトへの反映はリリース後） |
| 2026-12-13 17:18 | 3 | review-loop R1: CHANGES REQUESTED（Medium 7 件: ステージングの複製、Paygent、WooCommerce 無効、未完成の申し込み、管理画面ごとのオプション読み込み、テスト 2 件）。7e116590 で修正、Low 4 件・対象外 3 件を backlog へ |
| 2026-12-13 17:37 | 3 | review-loop R2: APPROVE（R1 の 7 件はミューテーションで解消を実測。新規 Medium 2 件〔必須項目がフォームより厳しい、cron で判定が分かれたストアが通知なしで止まる〕と Low 2 件を cca75243 で修正、Low 2 件を backlog へ）。PHPUnit 1538 件、lint green |
| 2026-12-13 17:41 | 4 | upstream へ push（1833117a、T=2026-12-13T08:40:42Z）、PR #406 作成 |
| 2026-12-13 17:51 | 6-7 | G1: CI green。Codex 指摘なし（収束）、Copilot 2 件（G1-2 修正 4b908d2d、G1-1 誤検知で保留）。PHPUnit 1539 件 green |
| 2026-12-13 18:35 | 6-7 | G2: CI green。Copilot 1 件（G2-1 site hash の保存失敗、45cddd31 で修正）。PHPUnit 1541 件 green |
| 2026-12-13 18:52 | 6-7 | G3: CI green。Copilot 2 件（G3-1 WooCommerce 無効時の送信、G3-2 ボタンと承認の競合）を 5e96a1bd で修正。依頼 3 回に達したので再依頼なし。PHPUnit 1543 件 green、CI green |
| 2026-12-13 18:56 | 8 | 最終報告 |
