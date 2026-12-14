# dev-cycle 状態: fix/374-law-line-breaks
- CI: あり
- 記録: docs/reviews/fix/374-law-line-breaks/
- タスク: #374 特定商取引法の複数行の欄で入れた改行が、[jp4wc_law] の表では1行につながる
- 開始: 2026-12-14
- 引数: auto-commit
- PR: #410 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/410
- 現在のステップ: 完了（最終報告）
- Copilot: 依頼 1 回 / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## 計画で決めたこと（承認済み）
- 出力時だけ変換（保存値は入力のまま）。`wp_kses()` の後で、地の文の改行の前に `<br />` を入れる（`wpautop()` は使わない）
- `<br>` で終わる行（後ろに空白・タブだけ）の改行は変えない（3.4.x までの `<br>`＋改行のお店の表示を保つ）。タグの中の改行も変えない
- 改行は `\r\n|\r|\n` を明示（`\R`・`/u` は使わない）。全 14 項目に同じ処理
- KB `kb/10-commercial-law.md` の原稿を直す（再送は 3.5.0 のタグの後）。`docs/law.md` は範囲外（backlog R1-X1）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-14 | 1 | 計画承認 |
| 2026-12-14 | 2 | 実装コミット 2 件（aae7c897 fix + テスト、7149bfd2 KB 原稿）。composer lint green、PHPUnit 1572 件 green。新テスト 16 ケースのうち 7 件（改行の変換）が修正なしで失敗。`nl2br()` を kses の後に置く版は 10 件、前に置く版は 11 件失敗（`<br>`＋改行・空行・属性値の中・複数行のタグ） |
| 2026-12-14 | 2 | 見た目: tests サイトの [jp4wc_law] ページ（ゲスト、1280/390）。全項目 1 行の値は upstream/main と画素単位で同一（compare exit 0、--allow-same-dom: img も CSS も無いページ）。改行を含む値（所在地 2 行、商品以外の費用 3 行、返品の空行、支払い方法の `<br>`＋改行）は改行した行だけ高くなり（1448→1601 / 1501→1552）、`<br>`＋改行の行は変更前と同じ 2 行（意図どおり）。設定画面で Enter を入れて保存→読み込み直して 3 行のまま→表も 3 行、を Playwright で確認。ページと値は片付け済み |
| 2026-12-14 | 3 | review-loop R1: Critical/High なし（APPROVE）。Medium 1 件（R1-1 不正な UTF-8 の値の改行をテストが固定していない）を 8fa801b0 で修正（`/iu` への変異を新テストだけが捕捉）、Low 5 件を backlog へ |
| 2026-12-14 | 3 | review-loop R2: R1-1 解消、新規指摘なし → APPROVE。composer lint green、PHPUnit 1573 件 green |
| 2026-12-14 | 4 | upstream へ push（HEAD 5284da09、T=2026-12-14T07:14:09Z）、PR #410 作成（milestone Version 3.5.0） |
| 2026-12-14 | 5-6 | CI green（5284da09、run 49233536957 の 5 ジョブ）、Codex（@codex review）と Copilot に依頼。両方とも応答 |
| 2026-12-14 | 7 | G1: Copilot 新規 0（Approval recommended × 2）、Codex 新規 0（Didn't find any major issues）→ 両方とも収束 |
| 2026-12-14 | 8 | 最終報告（final-report.md） |
