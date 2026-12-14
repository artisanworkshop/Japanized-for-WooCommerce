# dev-cycle 状態: fix/373-law-table-style
- CI: あり
- 記録: docs/reviews/fix/373-law-table-style/
- タスク: #373 特商法の表（[jp4wc_law]）に縞模様・罫線・項目名の列幅を付ける（プラグイン独自の CSS を表を出すページでだけ読み込む）
- 開始: 2026-12-14
- PR: 未作成
- 現在のステップ: 3(review-loop)
- オプション: auto-commit
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## 決定事項(計画承認時、AskUserQuestion)
1. 表のクラス `wp-block-table is-style-stripes` は外し、`jp4wc-law-table` にする
2. 画面幅 600px 以下は縦積み(項目名の下に値)
3. 店舗管理者向けのお知らせ `.jp4wc-law-notice` には見た目を付けない

## 開発サイト(http://localhost:8890)に作ったもの(最後に片付ける)
- `wc4jp-law-*` 14 個に値を入れた(もとはすべて空)
- 固定ページ `/law/`(「特定商取引法に基づく表記」、[jp4wc_law])
- 固定ページ `/law-with-table/`(「特商法と表ブロック」、表ブロック(縞)+ [jp4wc_law])
- Storefront 4.6.2 を一時的に入れて確かめ、TT5 に戻して削除済み(`twentytwentyone` 等の不完全なフォルダーはコア更新の残りで、触っていない)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-14 17:25 | 1 | 計画承認(上の決定事項 3 件) |
| 2026-12-14 17:51 | 2 | ブランチ作成(upstream/main 2bb43deb) |
| 2026-12-14 18:20 | 2 | 実装コミット 3 件(a76ede6c fix / bc45c01a test / 66b9db5c docs)。composer lint・composer test-local(1576 件)・npm run build green、E2E admin-law-settings 8/8 green |
| 2026-12-14 18:40 | 2 | 新しいテストを旧コードで: PHPUnit 2 件(表のスタイル・コアの表のクラス)が落ち、E2E は #373 の 4 件が落ちて既存 4 件は通る(swap-run --ref upstream/main --path includes --path assets/css) |
| 2026-12-14 18:45 | 2 | 見た目: wp-visual-diff(開発サイト、ja、TT5 1.6、WP 7.2)top / law / law-with-table × 1280 / 390。compare.py exit 1、差は law と law-with-table の高さだけ(意図した差)、top は差なし。変更前は項目名の列 91px(表ブロックありのページは4字幅)・罫線なし、変更後は 9em の列(8字まで1行、17字は2行)・罫線・縞、390 で縦積み、横スクロールなし、CSS は head に inline。暗い配色(body を #1b1b1b / #f0f0f0)でも読める。Storefront(クラシック、WP 7.2)でも CSS は head に移って当たる(テーマのセルの背景が縞に重なるが読める) |
