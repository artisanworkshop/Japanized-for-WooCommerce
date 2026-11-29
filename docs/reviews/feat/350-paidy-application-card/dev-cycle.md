# dev-cycle 状態: feat/350-paidy-application-card
- CI: あり
- 記録: docs/reviews/feat/350-paidy-application-card/
- タスク: issue #350 [販促表示の刷新] T3 Paidy 申し込みの導線を、初回だけの転送と決済タブのカードに変える（3.3.0）
- オプション: auto-commit
- 開始: 2026-11-30
- PR: 未作成
- 現在のステップ: 4（push・PR 作成）
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-30 | 1 | 計画承認（要判断 A: 転送の判定は店舗管理者が開く通常の管理画面だけ / B: カードの条件に「申し込み済みでない」「ペイジェント経由の Paidy を使っていない」を追加 / C: `wc_paidy_show_pr_notice` は更新時に消さない、すべて既定どおり） |
| 2026-11-30 | 2 | 実装コミット a279ab7（転送を初回だけに・JP4WC_Paidy_Card・REST・単体テスト 2 ファイル）、530f533（カード・`paidy_pr` 通知の削除・ビルド・翻訳 5 件追加 / 1 件削除。.mo の差はちょうどその分、JSON は settings の 1 本だけ）、24e8699（E2E）。composer lint / test-local green（1249 件）、PaidyCard.js と spec は lint-js 指摘なし（PaymentSettings.js の既存 12 件は main と同じ）。ミューテーション 13 件中 12 件を検出、残る 1 件は等価（`never` の早期 return）なのでコードから削除 |
| 2026-11-30 | 2 | E2E `admin-paidy-card.spec.ts` 5 件 green、`admin-recommendations` / `admin-settings` 9 件 green（wp-env 8891） |
| 2026-11-30 | 2 | 見た目の確認（wp-env 8890、ja、Chrome）: 決済タブの先頭にカード、1280px・782px。wp-env で「あとで」を 181 日前にして `jp4wc_version` を 3.2.0 に下げ、支払い済みの注文を作ってフロントを 1 回開く → 状態が `again`、表示に戻ることを確認。3.2.1 が残したフラグは最初の管理画面で消えた（注文が無く転送なし）。終了後に注文とオプションを削除。wp-visual-diff はログインが要る管理画面の新しい UI のため対象外 |
| 2026-11-30 | 3 | review-loop R1: APPROVE（Critical/High なし、独立サブエージェント併用）。Medium 3 件を修正: R1-1 転送の判定を GET に限る 5c41c59、R1-2 カードの再表示の前に状態を DB から読み直す d3f3bd5、R1-3 E2E の「出さない」をカードの答えのあとに確かめる 6320ba7。いずれもミューテーションで検出を確認。Low 1 件・対象外 1 件を backlog。composer test-local 1250 件 green |
| 2026-11-30 | 3 | review-loop R2: APPROVE（R1-1〜3 すべて解消、新規 Critical/High なし。独立サブエージェントもミューテーションで測り直した）。差分起点より前のコードへの指摘 R2-X1（GET の操作リンクも転送に飲まれる、Low）を backlog |
