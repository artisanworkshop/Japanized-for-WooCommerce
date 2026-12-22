# dev-cycle 状態: feat/425-hide-cod-for-pickup
- CI: あり
- 記録: docs/reviews/feat/425-hide-cod-for-pickup/
- タスク: #425 店舗受け取りのとき、代金引換(cod・cod2)と代引き手数料を出さない設定
- 開始: 2026-12-22
- 引数: auto-commit
- PR: #434 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/434
- 現在のステップ: 完了(マージ待ち)
- Copilot: 依頼 1 回 / 収束(G1 で新規指摘なし)
- Codex: 依頼 2 回 / 収束(G2 で新規指摘なし)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-22 | 1 | 計画承認。ユーザー判断: 設定にして全サイト既定オフ / 荷物が分かれるときは 1 つでも受け取りなら隠す / 「店頭払いを受け取りのときだけ出す」は別の issue |
| 2026-12-22 | 2 | 実装 413d1f7f・e55932f0・a34a978e。`composer lint` green、`tests/Unit` 1,692 件 OK(WC 11.2.1・11.3.1。DB とファイルを分けた 4 分割の並列実行)。変異 13 種をすべて狙ったテストが捕まえた。途中で、余分と分かった `needs_shipping()` の条件を外した(WooCommerce 8.0〜11.3 は、配送の要らないカートの配送方法を空にする) |
| 2026-12-22 | 2-5 | 見た目(e55932f0、日本語、幅 1440px): 変更前との差は追加した段(136px)だけ。訳も表示。`.wordpress-org/screenshot-3.png` を差し替え。E2E 42 件 OK(a34a978e。`admin-settings`・`admin-settings-save-notice`・`admin-tab-suggestions`・`admin-paidy-card`・`checkout-*`)。テストサイトの設定は元に戻した |
| 2026-12-22 | 3 | review-loop R1 CHANGES REQUESTED(Medium 1: WooCommerce Subscriptions で主カートの手数料の明細だけが消える)→ ede146c1 で修正 → R2 APPROVE。`tests/Unit` 1,693 件 OK(ede146c1、WC 11.2.1・11.3.1)、`checkout-classic`・`checkout-cod-local-pickup` 8 件 OK(ede146c1)。ビルドの差分なしなので、画面は e55932f0 の測定が最終のビルドの結果 |
| 2026-12-22 | 4 | push(ef21b162、T=2026-12-22T14:21:25Z)、PR #434 作成 |
| 2026-12-22 | 7 | G1: Codex 1 件(High、更新中の版の混在)を 7df60bd2 で修正。Copilot は収束 |
| 2026-12-22 | 8 | G2: Codex 指摘なしで収束、CI green。最終報告を作成 |
