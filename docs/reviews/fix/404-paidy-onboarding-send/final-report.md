# dev-cycle 最終報告: fix/404-paidy-onboarding-send
## 開発内容
- タスク: #404 Paidy らくらく設定の申し込みが、決済の設定が無いストアから送られない不具合の修正と、止まっているストアの救済（3.4.3）
- PR: #406 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406
- 承認された計画の要約:
  - 送信のフックを条件の外に出し、`pre_update_option_` で送る。失敗したら step 1 で保存し、JS は応答の step で画面を決める。
  - 止まっているストアのうち、site hash の無いストアは WP-Cron で 1 回だけ自動で送る。hash のあるストアには、通知と「確認して送り直す」ボタンを出す。
- コミット:
  - 6926c4d8 fix(paidy): send onboarding applications without the gateway settings
  - 7bf15390 test(e2e): cover applying from the Paidy wizard
  - cf4508d6 fix(paidy): show the unsent application notice to users who can send it
  - 3951c7db docs: describe a failed Paidy application send in the KB manuscript
  - 7e116590 fix(paidy): send an unsent application only when it can be sent as it is（R1）
  - cca75243 fix(paidy): ask about an unsent application the scheduled run left alone（R2）
  - 4b908d2d fix(paidy): count an application ID that could not be saved as a failed send（G1-2）
  - 45cddd31 fix(paidy): send no application with a site hash the site could not keep（G2-1）
  - 5e96a1bd fix(paidy): keep an approval that arrives while the form is reopened（G3-1, G3-2）
  - ほかに記録用の docs コミット
- 計画からの変更・逸脱（PR 本文にも記載）:
  - 自動送信の範囲を狭めた。条件は、フォームの必須項目がそろっていること、URL のホスト名が同じこと、Paygent 経由の Paidy でないこと、WooCommerce が有効なこと。外れたストアには通知で確認を求める。
  - cron の実行時に判定が変わったストア（`skipped`）にも、通知を出す。
  - 申込設定の REST スキーマの `representativeDateOfBirth` を `'string'` にした（ユーザー承認）。
  - 通知の権限を `manage_woocommerce` と `manage_options` の両方にした。cron が動かない場合の通知を出す（ユーザー承認）。
  - 記録の状態 `reopened` を足した。テスト用の口（`$environment_type`、`$woocommerce_loaded`）を足した。
  - ブランチ名を `fix/404-paidy-onboarding-send` にした。

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 7、Low 4、対象外 3 | 7 | 7 |
| R2（APPROVE） | 新規 Medium 2、Low 4 | 4 | 2 |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 2 | 1 | 1 | 未収束 |
| G2 | Copilot | 1 | 1 | 0 | 未収束 |
| G3 | Copilot | 2 | 2 | 0 | 上限（3 回目でも新規指摘あり。修正済み） |

### 修正した指摘
| ID | bot | 重大度 | 内容 | コミット | スレッド |
|---|---|---|---|---|---|
| G1-2 | Copilot | Medium | 申込 ID の保存に失敗しても成功を返していた | 4b908d2d | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406#discussion_r4903200420 |
| G2-1 | Copilot | Medium | site hash の保存に失敗しても、保存されていない hash で送っていた | 45cddd31 | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406#discussion_r4903280153 |
| G3-1 | Copilot | Medium | WooCommerce が無効でも送信に進み、fatal になりうる | 5e96a1bd | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406#discussion_r4903395505 |
| G3-2 | Copilot | Medium | ボタンの処理中に届いた承認を step 1 で上書きしうる | 5e96a1bd | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406#discussion_r4903395517 |

### 修正しなかった指摘（PR 上で未解決のまま残してある）
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G1-1 | Copilot | Low（誤検知） | 新しいメソッドの呼び出しはクラス自身のコンストラクター内で、同じファイルから読み込まれるので、版が混ざる更新中も分かれない | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/406#discussion_r4903200397 |

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/49095063364 green（5e96a1bd）
- 品質チェック: `composer lint` 0 件、`composer test-local` 1543 件 OK、`npx wp-scripts build`
- E2E（ローカルのみ）: `admin-paidy-wizard-apply.spec.ts` 3 件（レビュー前に実施。その後の変更は PHP だけ）
- 見た目: 対象外（管理画面の通知とウィザードのエラー表示だけで、テーマやフロントの表示は変えていない）

## 次にできること（人間の判断）
- G1-1 を見直すなら: `/dev-cycle fix G1-1` または `/fix-copilot-review 406`
- Copilot は 3 回目でも新規指摘があった（「上限」）。数時間後に `/fix-copilot-review 406` を実行して、遅れて届いた指摘が無いか確かめることを推奨
- wp-env での手動確認（モックの仲介サーバー）は review-loop の前の状態で行った。R1 以降の変更（自動送信の条件、`skipped` の通知、保存失敗の扱い、ボタンの書き換え）は PHPUnit でだけ確かめている
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`
- リリース（3.4.3）: bump で changelog を書く、KB 原稿をサイトへ送り直す、タグの後に新しい文字列を translate.wordpress.org で訳す、止まっているストアに更新をお願いする
- #405（ウィザードの再取得ループ）は別の PR。ウィザードのビルドと翻訳 JSON が衝突する見込み
