# dev-cycle 状態: fix/373-law-table-style
- CI: あり
- 記録: docs/reviews/fix/373-law-table-style/
- タスク: #373 特商法の表（[jp4wc_law]）に縞模様・罫線・項目名の列幅を付ける（プラグイン独自の CSS を表を出すページでだけ読み込む）
- 開始: 2026-12-14
- PR: #413 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/413(head は upstream のブランチ)
- 現在のステップ: 完了(最終報告 final-report.md)
- オプション: auto-commit
- Copilot: 依頼 2 回 / 収束(G2 の見出しは既出の G1-1 / R1-L1)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## 決定事項(計画承認時、AskUserQuestion)
1. 表のクラス `wp-block-table is-style-stripes` は外し、`jp4wc-law-table` にする
2. 画面幅 600px 以下は縦積み(項目名の下に値)
3. 店舗管理者向けのお知らせ `.jp4wc-law-notice` には見た目を付けない

## 開発サイト(http://localhost:8890)に作ったもの(2026-12-14 18:47 に片付け済み)
- `wc4jp-law-*` 14 個に値を入れた(もとはすべて空)
- 固定ページ `/law/`(「特定商取引法に基づく表記」、[jp4wc_law])
- 固定ページ `/law-with-table/`(「特商法と表ブロック」、表ブロック(縞)+ [jp4wc_law])
- Storefront 4.6.2 を一時的に入れて確かめ、TT5 に戻して削除済み(`twentytwentyone` 等の不完全なフォルダーはコア更新の残りで、触っていない)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-14 17:50 | 1 | 計画承認(上の決定事項 3 件) |
| 2026-12-14 17:51 | 2 | ブランチ作成(upstream/main 2bb43deb) |
| 2026-12-14 17:56 | 2 | 実装コミット 3 件(a76ede6c fix / bc45c01a test / 66b9db5c docs)。composer lint・composer test-local(1576 件)・npm run build green、E2E admin-law-settings 8/8 green |
| 2026-12-14 17:58 | 2 | 新しいテストを旧コードで: PHPUnit 2 件(表のスタイル・コアの表のクラス)が落ち、E2E は #373 の 4 件が落ちて既存 4 件は通る(swap-run --ref upstream/main --path includes --path assets/css) |
| 2026-12-14 17:59 | 2 | 見た目: wp-visual-diff(開発サイト、ja、TT5 1.6、WP 7.2)top / law / law-with-table × 1280 / 390。compare.py exit 1、差は law と law-with-table の高さだけ(意図した差)、top は差なし。変更前は項目名の列 91px(表ブロックありのページは4字幅)・罫線なし、変更後は 9em の列(8字まで1行、17字は2行)・罫線・縞、390 で縦積み、横スクロールなし、CSS は head に inline。暗い配色(body を #1b1b1b / #f0f0f0)でも読める。Storefront(クラシック、WP 7.2)でも CSS は head に移って当たる(テーマのセルの背景が縞に重なるが読める) |
| 2026-12-14 18:23 | 3 | review-loop R1: Critical/High なし、Medium 2 件(R1-1 上書きの重み、R1-2 列幅の E2E)を修正(245f3bd3・4b2ea970)、Low 3・対象外 2 を backlog。R2: 解消をミューテーションで確認、新規 Low 2 を backlog → APPROVE(ca75d80b) |
| 2026-12-14 18:23 | 4 | upstream へ push(T=2026-12-14T09:23:36Z、HEAD ca75d80b)、PR #413 作成(milestone Version 3.5.0、Fixes #373) |
| 2026-12-14 18:35 | 7 | G1(ca75d80b): CI green、Codex 指摘なし → 収束。Copilot は自動レビューの見出しのみ(G1-1、backlog R1-L1 と同じ、保留)、依頼後のレビューは Approval recommended。修正なし |
| 2026-12-14 18:37 | 7 | G1 の記録(7ff625c8)を upstream へ push(T=2026-12-14T09:35:58Z)、PR にラウンドのサマリを投稿。G2: CI 待ちの後 Copilot のみに依頼(2 回目) |
| 2026-12-14 18:47 | 7 | G2(7ff625c8): CI green、Copilot はスレッドなし・見出しは G1-1 / R1-L1 と同じ(既出)→ 収束。両 bot 収束 |
| 2026-12-14 18:47 | 8 | 開発サイトの片付け: `wc4jp-law-*` 14 個を空に戻した(空でないもの 0 件を確認)、固定ページ 82(/law/)・83(/law-with-table/)を完全に削除 |
| 2026-12-14 18:49 | 8 | 最終報告 final-report.md |
