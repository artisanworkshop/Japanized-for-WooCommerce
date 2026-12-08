# dev-cycle 状態: fix/369-single-delivery-record
- CI: あり
- 記録: docs/reviews/fix/369-single-delivery-record/
- タスク: issue #369 ブロックの注文を編集画面で『更新』すると、配達日時の記録が2つになり、メールに2回出る・食い違う（一覧の『配達』列も空）
- 開始: 2026-12-08
- 引数: auto-commit
- PR: #397 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/397
- 現在のステップ: 完了(最終報告済み)
- Copilot: 依頼 1 回 / 収束(G1 で新規指摘なし)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## 決定事項(2026-12-08、ユーザー)
- 編集場所は『配達詳細』の箱だけ。『配送』の鉛筆フォームから配達の select 2つを外す(WooCommerce は値が空のフィールドを鉛筆フォームに出さないため、鉛筆フォームだけにはできない)。#368 の `keep_saved_value_in_admin_options()` は削除し、#396 の changelog の #368 行は #369 と合わせて書き直す
- ~~すでに2つの記録が食い違っている注文は `_wc_other/jp4wc/delivery-*` を正~~ → R1-1 で再確認(2026-12-08、ユーザー): **`wc4jp-delivery-*` を正**。最初の質問では、#368 の経路(配達日が選択肢から外れた後に何も触らず『更新』し、WooCommerce が `_wc_other` を先頭の選択肢で上書き)が漏れていた。食い違う経路3つのうち2つ(#368・箱だけ直した)で `wc4jp-*` が正しく、3.4.1 では箱・一覧・Pro・wcpdf もそれを出していた。次の『更新』で箱の値(= `wc4jp-*`)を `_wc_other` に保存して `wc4jp-*` を消す流れは同じ

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-08 | 1 | 計画承認(上の決定事項、注文単位の判定、旧版で `wc4jp-*` にだけある値は失わない) |
| 2026-12-08 | 2 | 実装コミット dfd75d1c(fix + テスト 28 件: 書き換えた test-jp4wc-delivery-admin-order-fields.php 16 件、新規 test-jp4wc-delivery-order-record.php 12 件)・e8418cd5(CLAUDE.md / AGENTS.md の #368 の規則を書き換え、KB 05)。composer lint green、PHPUnit 1444 件 green。修正を外すと 20 件(編集画面 12・読み出し 8)が落ち、連携側だけ外すと箱の変更のテストが、配達クラスだけ外すと 8 件が落ちることを確認 |
| 2026-12-08 | 2 | wp-env tests(WC 11.3.1、HPOS、WP_ADMIN の WP-CLI で WooCommerce 本体の保存が優先度 40 に付いた状態): 鉛筆フォームに配達の select 無し・『配送』欄の表示は残る、箱は `_wc_other` の値、箱で日付を変えて処理中にすると `_wc_other` だけ新しい値・`wc4jp-*` 無し、一覧の列は更新前後とも値を表示、処理中メールは「Additional information」に日付・時間帯が1回ずつ。設定は元に戻し、確認用の注文は削除 |
| 2026-12-08 | 3 | review-loop R1: CHANGES REQUESTED(High 1・Medium 3・Low 6・対象外 1)。R1-1 は決定事項(2)の再確認でユーザーが「`wc4jp-*` を正」に変更。修正 7fa4ed9f、lint green、PHPUnit 1450 件 green。backlog へ R1-X1・R1-L2・R1-L4 |
| 2026-12-08 | 3 | review-loop R2: APPROVE(R1 の4件すべて解消、新規 Critical/High なし)。Low の R2-1・R2-2・R2-L1 は修正(31199929)、R2-X1 は backlog。lint green、PHPUnit 1451 件 green。ループ終了 |
| 2026-12-08 | 4 | upstream へ初回 push(HEAD 2e645c8a、T=2026-12-08T07:53:34Z)、PR #397 作成(マイルストーン Version 3.4.2) |
| 2026-12-08 | 5-6 | CI green(run 48014601651、WC 10.2.2 / 10.6.2 / latest)の後、Codex(@codex review)と Copilot に同時に依頼 |
| 2026-12-08 | 7 | G1: Codex 0 件、Copilot 0 件(「Needs a closer look」と「No open issues」)。両 bot が収束 |
| 2026-12-08 | 8 | 最終報告 |
| 2026-12-08 | 8 | 最終報告の前の確認: wp-env での確認が R1 の修正の前(dfd75d1c)だけで、2つの記録を持つ注文は未確認だった。c33c53c2 でやり直した(同じ注文・食い違う注文、HPOS のカスタムフィールドの保存まで再現)。期待どおり。修正を外すと 35 件中 24 件が落ちることも測り直した。PR 本文を更新し、PR にコメントで追記 |
