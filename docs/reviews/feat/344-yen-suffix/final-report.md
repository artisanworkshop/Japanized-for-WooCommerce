# dev-cycle 最終報告: feat/344-yen-suffix

## 開発内容
- タスク: #344 日本円の金額を「1,000円」（後ろに円）で表示する設定を追加する（マイルストーン Version 3.3.0）
- PR: #359 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/359
- 承認された計画の要約: 一般タブのトグル（`wc4jp-yen-suffix`）で、WooCommerce が読む値を変える `JP4WC_Yen_Suffix` を追加。JPY の記号を「円」（`jp4wc_yen_suffix_symbol` で変更可）、`wc_price()` の JPY の書式を後ろ置き、店舗の通貨が JPY のあいだ `woocommerce_currency_pos` を `right` と読ませる（Store API・ブロック・アナリティクス用）。保存値は守る（書き込みの拒否、WooCommerce の一般設定の項目を無効化して保存を飛ばす）。readme・docs に記載
- コミット:
  - ab3001c feat: show amounts in Japanese yen as "1,000円" when the setting is on
  - e3f2743 feat(admin): add the "1,000円" toggle to the General tab
  - 8267980 docs: describe the "1,000円" display setting
  - d33347a fix: store the currency position sent with a save that switches to yen（R1-1〜R1-3）
  - f4706fa docs: name WooCommerce's "通貨記号の位置" and when it is locked（R1-4）
  - 593bf67 docs: say which write of the currency position the yen suffix makes（R2-1）
  - 58e088b docs: record the review-loop rounds of #344
  - c4f55d4 docs: record dev-cycle gate round 1
  - be07b51 docs: record dev-cycle final report
  - （この追記のコミット）docs: add the E2E run to the dev-cycle final report
- Issue からの逸脱（計画承認時に決定したもの + 実装で足したもの。PR 本文に記載）:
  - WooCommerce の通貨のプルダウンも「日本円 (円)」になる（ラベルを `get_woocommerce_currency_symbol( $code )` で作るため）
  - フックは常に登録し、コールバックで設定を見る
  - JPY の店の JPY 以外の金額は `wc_price()` の経路だけ保存値の位置に戻す
  - 保存値を守るため sanitize フィルターを追加（送られない select に WooCommerce が既定の `left` を入れる経路、同じ保存で通貨を変える経路）
  - 店舗の通貨が JPY でないときの注意は、トグルがオンのときだけ出す

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | High 1・Medium 3・Low 5・対象外 2 | 4（R1-1〜R1-4） | 7（R1-L1〜L5、R1-X1〜X2） |
| R2 | 新規 Low 1（R2-1 docblock の食い違い） | 1（R2-1） | 0 |

R2 で APPROVE（R1 の指摘すべて解消。ミューテーション 3 件 CAUGHT）。

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 1 | 0 | 1 | 未収束 → G2 |
| G2 | Copilot | 0 | 0 | 0 | 収束（Approval recommended） |

### 修正した指摘
なし（ゲートでの修正は無し）

### 修正しなかった指摘（PR 上で未解決のまま残してある）
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G1-1 | Copilot | - | 誤検知: 「JSON に新しい 4 文字列が無い」。58e088b の JSON に訳つきで入っており、CI の翻訳ファイルのテストも通過（1 行の JSON の差分の読み違い） | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/359#discussion_r4751905533 |

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/46618280212 green（PHP 8.3 / WP 6.7 / WC 10.2.2、PHP 8.4 / WP 6.9 / WC 10.6.2、PHP 8.5 / WP latest / WC latest、PHPCS）
- 品質チェック: `composer lint` green、`composer test-local` 1286 件 green。新しいテスト + 翻訳 + 読み込みのテストを WooCommerce 11.3.1 でも実行（58 件 green）
- 見た目: `wp-visual-diff` でオフ（既定）の /shop/・/product/jacket/・/cart/（1280px）を main と比べて差なし（exit 0。wp-env に商品画像のファイルが無く前後とも同じ画像が欠けるため `--allow-broken --allow-same-dom`）。オンはブラウザーで確認（商品ページ・Cart ブロック・クラシックのチェックアウトの代引き手数料と合計・WooCommerce の一般設定の無効化と説明・通貨のプルダウン・一般タブのパネルと USD のときの注意）。WooCommerce の一般設定をフォームから保存しても保存値が変わらないことも確認

- E2E: wp-env のテストサイトで `admin-settings.spec.ts`・`admin-recommendations.spec.ts`（一般タブを開くもの）10 件 green（CI は E2E を走らせない）
- Issue #344 の確認項目のうち、ブラウザーで見ていないもの（テストでのみ確認）: Checkout ブロックと代引き手数料の行（開発サイトのチェックアウトはショートコード版。Store API のテストで `currency_suffix` を確認）、ミニカート、メール、注文一覧・注文編集、アナリティクス（いずれも `wc_price()` または Store API / `wcSettings` の経路で、テストが通る経路と同じ）

## 次にできること（人間の判断）
- PR 本文の文言（一般タブのラベル・説明・注意、WooCommerce の一般設定の説明）の確認
- 保留分の見直し: `/fix-copilot-review 359`（G1-1 は誤検知の見込み）
- backlog の Low（R1-L1 accounting.js の多通貨の再計算、R1-L2 wc/v3 PUT とシステムステータスの docs、R1-L3、R1-X1 / R1-X2 readme の既存 FAQ）を Issue にするか
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`。3.3.0 のバンプで `/release-bump add 359`、`.wordpress-org/screenshot-1.png` と説明の差し替え（R1-L5。3.3.0 の UI の PR はこれが最後）
- Pro の追随: artisanworkshop/jp4wc-pro#116
