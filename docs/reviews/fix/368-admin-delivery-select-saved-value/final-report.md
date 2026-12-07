# dev-cycle 最終報告: fix/368-admin-delivery-select-saved-value

## 開発内容
- タスク: issue #368 ブロックの注文を編集画面で『更新』すると、範囲外の配達希望日・時間帯が先頭の選択肢に書き換わる
- PR: #394 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/394(milestone Version 3.4.2)
- 承認された計画: WooCommerce 本体が注文編集画面の『配送』の編集フォームに入れる配達日・時間帯の select に、保存済みの値が選択肢に無いときはその値を先頭の選択肢として足す(`woocommerce_admin_shipping_fields` 優先度 20、`id` で判別、ラベルは値そのまま)。select はやめない。サーバー側のガードは不要(本体は送られた値をそのまま保存する)
- コミット:
  - 56ddd2a6 fix: keep the saved delivery date and time on the order edit form
  - 1016d494 docs: mark the admin delivery time overwrite as fixed by #368
  - fc076907 test: pin that the admin delivery fields are found by id(R1-1)
  - 2fec8e76 docs: record the dev-cycle plan and review-loop rounds for #368
- 設計ドキュメントからの逸脱: なし。#369(記録が 2 つある問題)は対象外として `save_meta_box()` に触れていない

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 1(R1-1 テストが `id` での判別を固定していない) | 1(fc076907) | 0 |
| R2 | 新規 0、R1-1 解消(ミューテーション 6 件すべて CAUGHT) | 0 | 0 |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 0(レビュー 2 本とも Approval recommended) | 0 | 0 | 収束 |

### 修正した指摘
なし(ゲートでの指摘なし)

### 修正しなかった指摘
なし

## 品質ゲート
- CI: PR #394 の head 2fec8e76 で green(testing.yml の PR 用 3 ジョブ)
- 品質チェック: `composer lint` green、`composer test-local` 1426 件 green、新しいテストファイルの `phpcs --standard=WordPress` 0 件
- 修正を外すと新しいテストのうち 3 件が落ちることを確認
- 実環境: wp-env の tests サイト(WooCommerce 11.3.1)で、`WP_ADMIN` を定義した WP-CLI から本体の配線のまま注文データのメタボックスを描画し、送られる値で保存。修正前は 2026-12-12 → 2026-12-18・18:00-20:00 → 14:00-16:00(issue の再現)、修正後はどちらも保存済みの値のまま。ブラウザでの確認は tests サイトの admin のパスワードが既定値でなく見送った
- 見た目: 対象外(管理画面の select に option が 1 つ増えるだけ)

## 次にできること(人間の判断)
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`
- マージ後に `release-bump add 394` で 3.4.2 の bump PR に changelog を入れる
- post-merge の蒸留候補: 「WC が注文編集画面に入れる追加欄の select は登録時の選択肢だけで、保存済みの値が無いと先頭が保存される」(CLAUDE.md の Common Pitfalls、AGENTS.md にも短いルール)
