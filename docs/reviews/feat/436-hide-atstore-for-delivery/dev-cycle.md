# dev-cycle 状態: feat/436-hide-atstore-for-delivery
- CI: あり
- 記録: docs/reviews/feat/436-hide-atstore-for-delivery/
- タスク: #436 宅配の注文では店頭支払い(atstore)を出さない設定
- 開始: 2026-12-24
- 引数: auto-commit
- PR: #440 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/440
- 現在のステップ: 完了
- Copilot: 依頼 2 回 / 収束(G2 で新規指摘なし)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-24 | 1 | 計画承認。ユーザー判断: 荷物が分かれるときは 1 つでも受け取りなら出す / 配送の要らない注文には今までどおり出す / 既定オフ |
| 2026-12-24 | 2 | 実装。`composer lint` green、PHPUnit 1,717 件 green(WC 11.2.1)、WC 11.3.1 で代引き・店頭支払いの 168 件 green。変異 9 件はすべて検出 |
| 2026-12-24 | 2-5 | 見た目(7b43c63e のビルド): 「支払方法設定」タブ(日本語、1440px)を変更前後で撮影。変更前は公開中の screenshot-3 と差なし。変更後は「店頭支払い」の下に 1 段(100px)増えただけで、訳が出る。既存の E2E 45 件のうち 43 件が通り、残り 2 件は単独で流し直して通った(1 件は新しい spec の期待値の誤り、1 件は並列実行中のログインの時間切れ) |
| 2026-12-24 | 3 | review-loop: R1 CHANGES REQUESTED(Medium 1・Low 2)、R2 APPROVE(R1 の修正で混入した Medium 1・Low 1 も修正)。すべて修正済み |
| 2026-12-24 | 3 | 32b3e811 で PHPUnit 1,718 件・lint green、購入手続きとマイアカウントの E2E 27 件 green。設定画面のコードは 7b43c63e から変わっていないので、2-5 の結果がそのまま最終のビルドの結果 |
| 2026-12-24 | 4-7 | PR #440 作成、CI green。G1: Copilot 1 件(修正 475af0bc)、Codex 0 件で収束 |
| 2026-12-24 | 7-8 | G2: Copilot 0 件で収束。最終報告を記録して完了 |
