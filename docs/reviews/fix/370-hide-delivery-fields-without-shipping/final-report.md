# dev-cycle 最終報告: fix/370-hide-delivery-fields-without-shipping

- タスク: issue #370（ブロックの購入手続きで、ダウンロード商品だけのカートでも配達希望日・時間帯の欄が出て、必須だと注文できない）
- PR: #388 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/388（マイルストーン Version 3.4.1、未マージ）
- CI: green（PR の 3 ジョブ。d79c31d3）
- review-loop: R2 で APPROVE（R1: High 1・Medium 2 を修正、対象外 High 1 は同じ修正で解消。R2: Low 1 を修正）
- ゲート: Codex・Copilot とも G1 で収束（指摘 0 件）

## 変えたこと
- Checkout block の『配達希望日』『配達時間帯』に `hidden` の条件（`cart.needs_shipping` が false）を付けた。WooCommerce 9.9 以降だけで、条件の最上位は `cart`（9.9.x でも評価できる形）
- 隠れた欄の値を注文から消す（`/checkout` ルートだけ）
- `jp4wc_delivery_check_data()` は配送の行が無い注文を確認しない（注文支払いページ・旧購入手続きの全部バーチャルの注文が「失敗」にされていた）
- テスト: ユニット新規 10 件＋支払い後の確認 1 件、既存 2 クラスを配送ありのカートに、E2E 2 件、E2E の global setup で Coming soon を切る
- KB 05・06 の原稿

## コミット
| sha | 内容 |
|---|---|
| 9bc87500 | fix: hide the Checkout block's delivery fields when the cart needs no shipping |
| e0cd4930 | test: check the delivery fields of the Checkout block end to end |
| 2a0278ea | docs: say the Checkout block hides the delivery fields without shipping |
| f61bccd3 | fix: make the delivery fields' hidden condition readable by WooCommerce 9.9（R1-1〜3） |
| a64f9deb | docs: say which orders without shipping the delivery check skips（R2-1） |
| d79c31d3 | docs: record review-loop rounds 1 and 2 for #370 |
| （このコミット） | docs: record dev-cycle gate round 1 and final report for #370 |

## 品質チェック
- `composer lint` green、`composer test-local` 1361 件 green、E2E checkout-blocks 6 件 green（wp-env tests、WC 11.3.1）
- ミューテーション: R2 で 5 件すべて捕捉

## 修正しなかった指摘（backlog）
- R1-L1（E2E のエラーの見方が広い）、R1-L2（400 の中身を見ていない）、R1-X2（登録されていない検証メソッド）、R1-X3（隠れた欄の古い日付で 400）、R1-X4（店頭受け取りで欄を隠すか）。`docs/review-backlog.md`

## マージの前後にすること
- 計画からの逸脱（PR 本文に記載）: 旧購入手続きの決済後の確認も、配送の行が無い注文を見なくなる。条件の形を最上位 `cart` に変えた（下限 9.9.0 は同じ）
- 3.4.1 の bump PR で `release-bump add 388`。changelog に書くこと: 配送の要らないカートで欄が消える（WooCommerce 9.9 以降）／ストア全体で配送を無効・配送方法 0 件の店でも消える／配送の行が無い注文を決済後に「失敗」にしなくなる（旧購入手続きの全部バーチャルの注文を含む）
- E2E は CI で走らない: マージ後に wp-env tests で `npx playwright test tests/e2e/checkout-blocks.spec.ts`
- KB 05・06 は 3.4.1 のリリース後に saai-knowledge-sync で送り直す
- 新しい翻訳文字列は無い
