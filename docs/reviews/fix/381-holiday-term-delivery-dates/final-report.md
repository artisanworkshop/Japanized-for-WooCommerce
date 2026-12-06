# dev-cycle 最終報告: fix/381-holiday-term-delivery-dates

- PR: #390 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/390（Closes #381、milestone Version 3.4.1）
- 状態: 完了（Codex・Copilot とも収束）。**マージは人間が行う**
- 引数: auto-commit（確認ゲートなし）

## 変更
- 『祝日期間』は、出荷日（配達日 − 配達予約可能開始日。未出荷曜日なら、未出荷曜日でない日まで 1 日ずつさかのぼる）が休暇に入る配達日を、ブロック・クラシックとも一覧から外す。休暇の前に出荷して休暇中に届く日は残る。一覧の最後の日は変えない
- 最初の出荷日は、今日（締め切り後は明日）から休暇にも未出荷曜日にも当たらない最初の日。片方だけ・逆順・読めない休暇は両方で「休暇なし」、7 曜日すべて未出荷は「なし」、ブロックの開始日も `(int)`、`date_i18n` のフィルターで数字が変わっても例外にならない
- 設定画面の説明文 2 つ（ja 翻訳つき）、KB 05・docs/delivery.md

## コミット（upstream/main 以降）
| sha | 内容 |
|---|---|
| f81c26a5 | fix: leave out delivery dates that would ship in the holiday term |
| 5ea59c02 | feat: explain the no-ship weekdays and the holiday term in the settings |
| 6d124622 | docs: describe the holiday term and no-ship weekdays in the delivery list |
| 4ca48f31 | fix: read the delivery list's dates without throwing（R1-1・R1-3・R1-4） |
| dcde3806 | fix: say how the shipping day is found in the delivery help texts（R1-2・R1-5） |
| 3fa905ed | docs: record review-loop round 1 for #381 |
| eab0b1f5 | fix: say the shipping day moves back past no-ship weekdays only（R2-1） |
| 87c0cab6 | docs: record review-loop round 2 for #381 |
| 890e24fe | docs: say only the weekday decides the shipping day's move back（G1-1 の誤読のもと） |
| fdc58d79 | docs: record dev-cycle gate round 1 |

## review-loop
- R1: Critical / High なし。Medium 4（テストの穴 2、説明文がコードと合わない、`date_i18n` のフィルターで例外）+ Low 1 を修正。ミューテーション 11 件すべて捕捉
- R2: APPROVE。R2-1 Low（説明文の言い回し）は未リリースの msgid なので修正

## ゲート
| bot | 依頼 | 結果 |
|---|---|---|
| Codex | 1 回（G1、`@codex review`） | 指摘なし → 収束 |
| Copilot | 2 回（G1・G2） | G1: 1 件（G1-1、誤検知で保留。コードはルール B どおりでテストが固定。誤読のもとの言い回しだけ 890e24fe で修正）。G2: 0 件・Approval recommended → 収束 |

## テスト・CI
- composer lint green、composer test-local 1383 件 green（R1 修正後）、配達日 + 翻訳テスト 66 件 green（R2 修正後）
- E2E（wp-env tests サイト、CI では走らない）: checkout-blocks / checkout-classic 10 件 green（実装時と fdc58d79 の 2 回）
- CI: 87c0cab6・fdc58d79 とも green

## 今回は直さない指摘（docs/review-backlog.md）
- R1-X1（期間が数字でない・大きすぎるとループが長い → #372 の範囲）、R1-X2（クラシックは送られた日付を一覧と照合しない）、R1-X3（docs/delivery.md の既定値の記載）、R1-L1（使わなくなった公開メソッドの docblock）— 未起票
- R1-L2・G1-1 — 対応不要

## マージ後
- `/release-bump add 390`（#389）。changelog の案:
  - `* **Fixed** - The "Holiday term" now leaves out every delivery date that would have to ship during the holiday, not only the first ones while today is inside it. A date ships the "Start Date" days before it, moved back past any no-delivery weekdays; dates shipped before the holiday that arrive during it stay, and the first delivery date counts from the first day that is neither in the holiday nor a no-delivery weekday. This applies to both the Checkout block and the classic checkout (#381)`
  - `* **Fixed** - A holiday term with only one date, a start date after the end date, or a date that cannot be read is now ignored at both checkouts (the classic checkout read an empty start date as a holiday up to the end date), and setting all seven no-delivery weekdays no longer stops the checkout from loading (#381)`
  - `* **Added** - The Shipment tab explains how the no-delivery weekdays and the holiday term decide the delivery dates offered (#381)`
- `/post-merge`

## 3.4.1 のタグ前
- screenshot-2（配送方法設定）に説明文 2 つが入ったので撮り直す。#372 と同じ PR で
- タグ後: 新しい 2 文字列を translate.wordpress.org で翻訳。KB 05（docs/knowledge/kb/05-delivery-date.md）をリリース後に wc4jp-pro.work へ再送（saai-knowledge-sync）

## 注意
- G1 の記録の push を一度 `origin`（フォーク）に送ってしまい、フォークにも同名ブランチがある（中身は upstream と同じ）。ブランチの削除はしていない
