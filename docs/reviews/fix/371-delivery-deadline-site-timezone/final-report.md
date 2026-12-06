# dev-cycle 最終報告: fix/371-delivery-deadline-site-timezone

## 開発内容
- タスク: issue #371「日本時間の0時〜9時は『最終集荷時間』が効かず、今日の日付が最初の配達希望日に出る」(マイルストーン Version 3.4.1、`auto-commit`)
- PR: #387 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/387

### 計画の要約(承認済み)
- ブロック・従来の購入手続きの両方で、締め切りを `current_datetime()` と `wp_timezone()` でサイトのタイムゾーンで判定する。「翌日」も同じ「今」から作る
- 締め切りが空欄・読めない値のときは、いつも翌日から(ユーザー判断)
- 従来の購入手続きでは、空の『配達予約可能開始日』を 0 として扱う(ユーザー判断でこの PR に含めた)
- 従来の一覧の UTC+12 以上でのずれは含めない(ユーザー判断。backlog P-1)

### コミット
| sha | メッセージ |
|---|---|
| 6b88a533 | fix: apply the delivery deadline in the site's time zone |
| 4b288f1c | docs: note the empty delivery deadline and the classic date list limit |
| 121145c7 | fix: take the next delivery day from midnight, and pin the empty deadline |
| 64b615b4 | docs: record the review-loop rounds for #371 |
| (この記録) | docs: record dev-cycle gate round 1 and final report |

設計ドキュメントからの逸脱: なし

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 3 / Low 4 / 対象外 4(Critical・High なし) | 3(R1-1 夏時間で翌日が飛ぶ → `tomorrow`、R1-2 空欄の判定のテスト、R1-3 実時間テストの強化) | 7(R1-L1〜L3、R1-X1〜X4。R1-L4 は PR 本文で対応) |
| R2 | 新規なし(ミューテーション 6/6 CAUGHT) | — | — |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Copilot | 0 | 0 | 0 | 収束(Approval recommended) |
| G1 | Codex | 0 | 0 | 0 | 収束(Didn't find any major issues) |

### 修正した指摘
なし

### 修正しなかった指摘(PR 上で未解決のまま残してある)
なし

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/47598490218 green(64b615b4)
- 品質チェック: `composer lint` green、`composer test-local` 1350 件 green、`npx wp-scripts build` で差分なし
- テストの有効性:
  - 旧ロジックへの変異(注入した「今」で旧のアルゴリズムを再現)で 9 件が赤になる
  - 開始日の修正を外すと 2 件が赤になる
  - R2 のミューテーション 6 件はすべて捕まった
- 見た目: 対象外(表示の構造は変えず、選択肢の日付だけが変わる。日付と `<option>` の出力はユニットテストで固定。画面での確認は行っていない)

## 次にできること(人間の判断)
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`
- 3.4.1 の bump PR で `release-bump add 387`
  - 店舗から見て変わることを changelog に書く: 締め切り後の 0〜9 時が翌日からになる、空欄の締め切りは終日翌日、従来の購入手続きで開始日が空の店舗に締め切り・祝日・未出荷曜日が効くようになる
- リリース後: KB 原稿 `kb/05-delivery-date.md` を saai-knowledge-sync で送り直す
- #372: 従来の購入手続きは『配達予約可能期間』が `''` だと日付が 1 つも並ばない(R1-X4)ので、あわせて扱う
- backlog の R1-X1(`docs/delivery.md` の例「18」)と R1-X3(ブロック側の開始日の `'2日'` で今日になる)は、別の issue にするか判断する
