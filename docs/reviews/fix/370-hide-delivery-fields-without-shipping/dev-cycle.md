# dev-cycle 状態: fix/370-hide-delivery-fields-without-shipping
- CI: あり
- 記録: docs/reviews/fix/370-hide-delivery-fields-without-shipping/
- タスク: issue #370 ブロックの購入手続きで、ダウンロード商品だけのカートでも配達希望日・時間帯の欄が出る（必須だと注文できない）(auto-commit)
- 開始: 2026-12-06
- PR: #388 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/388
- 現在のステップ: 完了（最終報告済み。マージはユーザー）
- Copilot: 依頼 1 回 / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## 決定事項(計画承認時、ユーザー確認済み)
- 表示条件は `cart.needs_shipping`（配送欄が出るときだけ出す）。ストア全体で配送を無効・配送方法 0 件の店でも欄が消える（changelog に書く）
- WC 9.9.0 以上だけ `hidden` の条件を付ける（9.8 以前は配列の `hidden` を検査しない。9.8 の条件は experimental の `rules` キーだけ）。それより前は今までどおり
- 条件の最上位は `cart`（R1-1。9.9.x はいつも `properties` に包んで評価するため。下限 9.9.0 は変えない）
- `jp4wc_delivery_check_data()` は配送の行が無い注文を対象外にする（R1-3。旧購入手続きの全部バーチャルの注文も「失敗」にされなくなる＝PR 本文の逸脱に書く）
- 配送不要のカートで送られてきた隠れた欄の値は、`/checkout` ルートだけで注文から消す（WC は experimental-blocks が無効だと隠れた欄の値も保存する。wp-env で注文 #25 に残るのを確認）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-06 | 1 | 計画承認（表示条件 cart.needs_shipping をユーザーが選択） |
| 2026-12-06 | 2 | 実装コミット 3 件（9bc87500 fix / e0cd4930 test / 2a0278ea docs）。composer lint・PHPUnit 1360 件 green、E2E checkout-blocks 6 件 green（wp-env tests、WC 11.3.1）。修正を外すとユニット 4 件・E2E 1 件が落ちることを確認 |
| 2026-12-06 | 3 | review-loop R1: CHANGES REQUESTED（High 1・Medium 2、対象外 High 1 は R1-3 で解消、Low・対象外 5 件は backlog）。修正 f61bccd3（条件の最上位を `cart` に＝WC 9.9.x でも評価できる形、下限 9.9.0 は変えず／配送の行が無い注文を `jp4wc_delivery_check_data()` の対象外に）。lint・PHPUnit 1361 件・E2E 6 件 green |
| 2026-12-06 | 3 | review-loop R2: APPROVE（R1-1〜3・R1-X1 解消、変異 5 件すべて捕捉、新規 Critical/High なし。R2-1 Low（docblock・KB の文言）は a64f9deb で修正） |
| 2026-12-06 | 4 | upstream へ push（d79c31d3、T=2026-12-06T05:21:02Z）、PR #388 作成（マイルストーン Version 3.4.1） |
| 2026-12-06 | 5-7 | CI green → G1 依頼（Codex・Copilot）。両 bot とも指摘 0 件で収束 |
| 2026-12-06 | 8 | 最終報告（final-report.md） |
