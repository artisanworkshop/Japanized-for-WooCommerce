# dev-cycle 状態: fix/447-no-time-zone-to-choose
- CI: あり
- 記録: docs/reviews/fix/447-no-time-zone-to-choose/
- タスク: issue #447(選べる時間帯が無いとき、クラシックでも欄を出さず必須にしない)
- 開始: 2026-12-25
- 指定: auto-commit
- PR: #449 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/449
- 現在のステップ: 8(完了)
- Copilot: 依頼 1 回 / 収束(G1)
- Codex: 依頼 1 回 / 収束(G1)

## 判断(ユーザー、2026-12-25)
1. 選べる時間帯が無いとき、時間帯の無い注文を受ける
2. 注文の支払いページで払う注文の必須の確認は、別の issue にする

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-25 18:16 | 1 | 計画承認 |
| 2026-12-25 | 2 | 実装コミット 4 件(542c101d・0db74573・514a3236・328838da)。`composer lint` green、PHPUnit 1,750 件 green |
| 2026-12-25 | 2-5 | 見た目を 328838da で測定(下) |
| 2026-12-25 | 3 | review-loop APPROVE(R2)。R1: Medium 1 件・Low 4 件を修正(78718c74)、backlog 3 件。支払いページの必須の確認は #448 |
| 2026-12-25 | 4〜7 | PR #449、CI green、G1 で両 bot とも指摘 0 件 |

## 見た目の確認(328838da。以後のコミットはテスト・コメント・文書だけなので最終のビルドの結果)
変更前は `swap-run.sh --ref upstream/main`。管理画面を含むので `measure.js` でなく Playwright のスクリーンショットを比べた。
- クラシックの購入手続き(1280 / 390): 時間帯あり(必須・任意)は前後で画素まで同じ。時間帯なしは欄と見出しが消え、希望日オン・時間帯なしは時間帯の欄だけが消えた(意図どおり)
- 配送タブの注意(1280 / 390、英語・日本語): 新しい 1 段落になり、日本語では訳で出る
- 既存の E2E: `checkout-classic`・`checkout-blocks`・`admin-settings`・`admin-shipment-time-zones` 37 件 green。新しいテストは変更前のコードで落ちる
