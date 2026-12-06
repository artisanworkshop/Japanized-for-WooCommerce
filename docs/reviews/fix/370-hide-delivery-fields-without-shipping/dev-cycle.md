# dev-cycle 状態: fix/370-hide-delivery-fields-without-shipping
- CI: あり
- 記録: docs/reviews/fix/370-hide-delivery-fields-without-shipping/
- タスク: issue #370 ブロックの購入手続きで、ダウンロード商品だけのカートでも配達希望日・時間帯の欄が出る（必須だと注文できない）(auto-commit)
- 開始: 2026-12-06
- PR: 未作成
- 現在のステップ: 3(review-loop)
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## 決定事項(計画承認時、ユーザー確認済み)
- 表示条件は `cart.needs_shipping`（配送欄が出るときだけ出す）。ストア全体で配送を無効・配送方法 0 件の店でも欄が消える（changelog に書く）
- WC 9.9.0 以上だけ `hidden` の条件を付ける（9.8 以前は配列の `hidden` を検査しない。9.8 の条件は experimental の `rules` キーだけ）。それより前は今までどおり
- 配送不要のカートで送られてきた隠れた欄の値は、`/checkout` ルートだけで注文から消す（WC は experimental-blocks が無効だと隠れた欄の値も保存する。wp-env で注文 #25 に残るのを確認）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-06 | 1 | 計画承認（表示条件 cart.needs_shipping をユーザーが選択） |
| 2026-12-06 | 2 | 実装コミット 3 件（9bc87500 fix / e0cd4930 test / 2a0278ea docs）。composer lint・PHPUnit 1360 件 green、E2E checkout-blocks 6 件 green（wp-env tests、WC 11.3.1）。修正を外すとユニット 4 件・E2E 1 件が落ちることを確認 |
