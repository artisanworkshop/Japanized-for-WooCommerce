# dev-cycle 最終報告: feat/349-recommendations-box

## 開発内容
- タスク: #349 [販促表示の刷新] T2 設定画面の「おすすめ」枠（エピック #347、Version 3.3.0、T1 #348 と同じリリース）
- PR: #356 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/356
- 計画: 同梱の 2 案（`pro`・`omotegae`）から、サイト内の情報だけで 1 件を選んで設定画面のタブの上に出す。共通の条件（manage_woocommerce、ja、全体のオフ、7 日の待ち、閉じた案は二度と出ない、30 日の休み、期間）、REST（GET / POST dismiss）、UTM 4 つ、アンインストールの掃除。タブの下の有料相談の枠は削除（ユーザー決定）
- コミット:
  - 5d87248 feat: choose the settings screen's recommendation on the site (#349)
  - b7420fc feat: show the Recommended box above the settings tabs (#349)
  - 3780c4e docs(readme): describe the settings screen's recommendations (#349)
  - 993d79a test(e2e): cover the Recommended box of the settings screen (#349)
  - 5c960ca test: check the paid order lookup in both order storages (#349)（R1-1）
  - 4fe94cc fix: show the Recommended box by the saved hide setting (#349)（R1-2）
  - a4c2852 test(e2e): answer the box's GET by the saved hide setting (#349)（R2-1）
  - fd70c93 docs: record the review-loop of the Recommended box (#349)
  - f18b808 docs: record dev-cycle gate round 1 (#349)
- 設計ドキュメント（#349）からの逸脱: スクリーンショットは最後の UI の PR の後に撮る。更新した店舗は「行が無ければ 7 日の待ちは済み」と読む（結果は #349 と同じ）。有料相談の枠の削除（ユーザー判断）。「過去 30 日に支払い済み」= 処理中・完了で作成日が 30 日以内

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 2、Low 6、対象外 1（Critical/High なし → APPROVE） | 2（R1-1、R1-2） | 7 |
| R2 | Low 1（R2-1、R1-2 のテストなので修正）→ APPROVE | 1 | — |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 1（本文の要約の 1 文） | 0 | 1 | 未収束 → G2 |
| G2 | Copilot | 0 | 0 | 0 | 収束 |

### 修正した指摘
なし（ゲートラウンドでのコード変更なし）

### 修正しなかった指摘（スレッドは無く、PR のサマリコメントに理由を記載）
| ID | bot | 重大度 | 理由 | 場所 |
|---|---|---|---|---|
| G1-1 | Copilot | Low | 誤検知。設定の読み込みに失敗しても、枠はサーバーの答えしか出さず、サーバーの `select()` が保存済みの `wc4jp-hide-recommendations` を読んで null を返す（`class-jp4wc-recommendations.php:137`、`test_rest_get_gives_the_item`） | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/356#pullrequestreview-6102364493 |

## 品質ゲート
- CI: fd70c93 green（https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/356/checks）。以後の push は docs だけで CI の対象外
- 品質チェック: composer lint OK、composer test-local OK（1207 件）、lint-js は新しい指摘なし、npm run build OK
- E2E: `tests/e2e/admin-recommendations.spec.ts` 5 件 green（wp-env 8891。CI では走らない）
- 見た目: wp-env 8890 の設定画面を Chrome で確認。`pro` を 1280px・420px、`omotegae`（一時的な mu-plugin）を 1280px、閉じる操作と再読み込み、一般タブのトグル、相談の枠が無いこと、ユーザーのロケール en_US で null。管理画面はログインが要るので `wp-visual-diff` は対象外。確認後に dev サイトを元に戻した

## 次にできること（人間の判断）
- 文言（PR 本文の「確認してほしいこと」）と、提供元の英語の msgid（Artisan Workshop LLC / Shinobiashi Inc.）の確認
- backlog（R1-L1〜L6、R1-X1）の扱い
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`。3.3.0 のバンプ PR では `/release-bump add 349`（changelog の行は #349 の案）
- 次の issue は #350 T3（Paidy 申し込みの導線）。この PR の `JP4WC_Recommendations::has_paid_orders_in_last_30_days()` と `update_jp4wc_version()` の初回判定を使う
