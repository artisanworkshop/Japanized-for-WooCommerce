# ナレッジと FAQ の原稿（販売サイト用）

販売サイト <https://wc4jp-pro.work/> の SAAI Knowledge に登録している、Japanized for WooCommerce（無料版）のナレッジベースと FAQ の原稿。**このフォルダーが正で、サイトの内容はここから作る**（サイトの編集画面で直したら、同じ修正をここにも入れる）。

- `kb/` — ナレッジベースの記事（投稿タイプ `saai_kb`）。1 ファイル 1 記事。
- `faq/` — よくある質問（投稿タイプ `saai_faq`）。1 ファイルが 1 つの質問と回答。
- `images/` — 記事に入れた画像（サイトのメディアに上げたものと同じファイル）。
- `manifest.json` — サイト上の ID との対応（カテゴリーのターム ID、ファイルごとの投稿 ID・状態・最後に送ったときのハッシュ、画像ごとのメディア ID と URL）。

無料版の商品ページ（商品 ID 1848、<https://wc4jp-pro.work/product/japanised-for-woocommerce/>）に、SAAI Knowledge for WooCommerce の紐づけ（`saai_linked_products`）で表示される。PRO の商品ページ（188）には紐づけていない（2026-12-05 の決定）。PRO のナレッジは jp4wc-pro リポジトリの `docs/knowledge/` にある。

`docs/` は GitHub Pages（`main` の `/docs`）として公開されているので、`docs/_config.yml` の `exclude` でこのフォルダーを外している。外すのをやめると、原稿と `manifest.json` が Pages に載る。

## 内容の元

- 機能の動きと FAQ は `readme.txt`（Description・Installation・Frequently Asked Questions・Changelog・External Services）から。readme に無いことは、コードで確かめた動きだけを書き、front matter の `source` にそのファイルを書く。原稿を書いていて見つけた readme の古い記述（FAQ と External Services の設定画面の場所、Installation の「WordPress 6.0」、送料無料の 1 行、WPML の FAQ）は、2026-12-06 に readme も直した。
- 「一般設定」タブの「クラシックチェックアウトのみ」の下にある「送料無料表示」は、配送料金を絞る（`woocommerce_package_rates`）ので Checkout Block とカートでも効く。原稿は画面の並びではなく、コードの動きに合わせた。
- 画面の表記（タブ名・項目名・ボタン名）は `i18n/woocommerce-for-japan-ja.mo` の訳をそのまま使い、「」で囲む。WooCommerce の画面（「設定 > 決済」、注文の状態の「保留中」「処理中」など）は WooCommerce の日本語の表記。
- `docs/*.md`（GitHub Pages のドキュメント。目次の版は 2.9.0 のまま）は写していない。
- サイトの古い固定ページ（`/about/jp4wc-shipment-setting/`・`/about/display-laws/`・`/features/`・`/about/what-data-does-jp4wc-track/`）は、ナレッジとは別のページとして残し、2026-12-06 に今の画面と機能に合わせて直した。2026-12-06 にナレッジを公開した後、4 ページとも関連するナレッジ（`/docs/<スラッグ>/`）へのリンクを 1 段落足した。
- PRO の機能（Checkout Block の住所自動入力、代引き手数料の段階表）は、写さずに PRO のナレッジ（`/kb/jp4wc-pro-…/`）へリンクする。無料セキュリティ診断の記事には、有料製品の案内を入れない。
- WPML の FAQ（readme の「Is the plugin compatible with multilingual sites?」、`faq/address-wpml.md`）は、コードにある判定だけを書いた: `JP4WC_Address_Fields` は、WPML の `ICL_LANGUAGE_CODE` が `ja` でないときに何もしない。ほかの多言語プラグインやサイトの言語は見ていない（readme の「other multilingual plugins」「site language」の記述は消した）。

## カテゴリー

親の「Japanized for WooCommerce」（`jp4wc`、`saai_order` 30）の下に、機能ごとのカテゴリーがある。ID と並びは `manifest.json` の `categories`。

- FAQ の一覧（`/faq/`）は、製品をまたいで、子カテゴリーの `saai_order` の順に並ぶ（見出しは子カテゴリーの名前だけ）。PRO の子が 10〜90、PDF 帳票 V2 の子が 110〜160 なので、こちらは 210〜280 にした。名前もほかの製品と重ならないようにした（「導入・ライセンス」「代引き手数料」「郵便番号の自動入力」は PRO にある）。
- ナレッジのサイドバーは、親 › 子 › 記事の階層で出る。
- 商品ページの「FAQ」タブは、紐づけた FAQ を `menu_order`（FAQ は持たないので全部 0）、次にタイトルの順で並べる。原稿の `order` は効かない。
- スラッグは `jp4wc-` で始める（PRO は `jp4wc-pro-`）。

## front matter

```
---
type: kb
slug: jp4wc-delivery-date
title: 配達希望日を選べるようにする
category: jp4wc-delivery
order: 10
products: [1848]
source: readme.txt (...), includes/class-jp4wc-delivery.php
---
```

- `kb` の `order` は `menu_order` になる（カテゴリーの中での並び）。
- `faq` の `order` は公開日時になる。FAQ の一覧は新しい順なので、`manifest.json` の `faq_date_base` から `order` 分だけ前の日時を付ける（`order` が小さいほど新しい＝先頭）。
- 値の後ろに `#` のコメントを書かない（値の一部として読まれる）。

## 本文の書き方（Markdown の一部だけ）

段落（1 段落は 1 行）、見出し `##`・`###`（ナレッジの記事には `##` が要る。FAQ の回答には使わない）、リスト `- ` と `1. `（入れ子なし）、表、コード ```` ``` ````、文中の `` `code` ``・`**太字**`・`[文字](URL)`（`https://` かサイト内の `/kb/<スラッグ>/`）、画像 `![説明](https://wc4jp-pro.work/wp-content/uploads/…)`（1 行に 1 つ、説明は必須）。

サイトは本文のショートコードを実行する（コードブロックの中も）ので、変換のときに `[` を `&#91;` にしている。`[jp4wc_law]` のようにショートコードの名前を書いても、ページにはそのまま文字で出る。

## 画像

`images/` の 12 枚のうち 11 枚は、設定画面のパネルだけを撮ったもの（2026-12-05、3.4.0。撮り直した画像は下に書く）。残りの 1 枚（`jp4wc-paidy-under-review.png`）は、Paidy の設定画面の「審査中」の表示。サイトのメディアに同じファイル名で上げてあり、ID と URL は `manifest.json` の `media`。

- wp-env の tests サイト（http://localhost:8891、管理者の言語を `ja`）を Playwright で開き、幅 1180・2 倍で撮った。Chromium は `--lang=ja-JP`（日付の入力を「yyyy/mm/dd」にするため）。
- 設定は保存していない。`/jp4wc/v1/settings` の GET の答えを画面の中で書き換えて、記事が「ON にします」と書いているスイッチだけを ON にした（どれを ON にしたかは各画像の説明文にある）。POST は止めた。
- tests サイトは USD の店なので、`jp4wcSettings.storeCurrency` を JPY に書き換えて撮った（通貨のお知らせを出さないため）。おすすめの枠、タブの PRO の 1 行、Paidy のカードは出していない。
- 代引き手数料の画像の「代引き手数料」「330」と、配達時間帯の 4 つの時間帯は、画面の中で入れた例。
- セキュリティの点数の画像は、tests サイトのそのときのチェック結果。
- 配達希望日・配達時間帯の 2 枚（`jp4wc-delivery-date.png`・`jp4wc-delivery-time.png`）は、2026-12-17 に 3.5.0 の画面で撮り直した（欄の幅、時刻の欄、ヘルプが変わったため）。パネルが画面より長いと管理バーが上に重なるので、画面の高さを 3200 にし、管理バーを CSS で隠して撮った。メディアの名前には `-1` が付いた。
- 支払方法設定の 2 枚（`jp4wc-payment-methods.png`・`jp4wc-cod-fee.png`）は、2026-12-23 に 3.5.1 の画面で同じように撮り直した（「店舗受け取りでは代金引換を表示しない」が加わり、欄の幅が変わったため）。このうち `jp4wc-payment-methods.png` は、2026-12-24 に 3.6.0 の画面でもう一度撮り直した（「宅配の注文では店頭支払いを表示しない」が加わったため）。
- Paidy の審査中の画像（`jp4wc-paidy-under-review.png`）は、2026-12-23 に 3.5.1 で撮った。`/wp/v2/settings` の GET を審査中（`currentStep` 2）の答えに差し替え、GET のほかは止めた（保存すると、本物の申し込みが送られることがある）。申し込みID は架空のもの。撮った後に、入力欄を 15 分間出す transient（`paidy_manual_settings_<ユーザー ID>`）を消す。
- 設定画面の項目やラベルを変えたら、その画像を撮り直してメディアに上げ直す（同じ名前のファイルがあると名前の後ろに `-1` が付き、ID と URL が変わるので、`manifest.json` と原稿の URL も直す）。

下書きのプレビュー（`/?post_type=saai_kb&p=<ID>&preview=true`）では、最初の画像が白い 4:3 の四角に見えることがある。Jetpack Boost が、トップページ（パス `/`）の LCP 画像向けの切り抜き（`resize`）を、同じパスで開くプレビューにも当てているとみられる（プレビューの画像は `resize=864,651`、トップページの LCP 画像は `870,654` だった）。公開済みの PRO の記事（`/docs/<スラッグ>/`）の画像には当たっていなかった（2026-12-05）。この原稿の記事は、公開したら `/docs/jp4wc-bank-transfer/` などの最初の画像で確かめる。プレビューで画像を確かめるときは、`img` の `src` を元のファイルに差し替えて見る。

## 機能を変えたとき

- readme の機能説明・FAQ を変えたら、対応する原稿も直す。設定画面の項目やラベルを変えたら、その記事の表記（と画像）も直す。
- 機能を足したら、記事か FAQ を足す。新しい分野なら子カテゴリーも足す（`jp4wc-<機能>`、`saai_order` は 2xx の空き）。
- 無料セキュリティ診断の送る項目・保存期間・使い道を変えたら、`kb/15-free-security-check.md` と `faq/security-*.md` も同じリリースで直す（利用規約・プライバシーポリシー・readme の External Services と揃える）。

## サイトへ反映する

変換・送信・`manifest.json` の更新のスクリプトと手順は、共有スキル `saai-knowledge-sync`（`~/Dev/claude-skills`）にある。

```bash
K=~/.claude/skills/saai-knowledge-sync/scripts/kbtool.py
python3 -I "$K" check   docs/knowledge                              # 原稿の検査
python3 -I "$K" payload docs/knowledge payload.json                 # 新規と、前回から変わった項目だけ
python3 -I "$K" apply   docs/knowledge payload.json results.txt     # サイトが返した ID・状態を manifest.json へ
```

`payload.json` と `results.txt` はリポジトリの外（作業用のフォルダー）に置く。

## 用語集は作っていない

SAAI Knowledge の用語集（`saai_glossary`）は、登録した用語をサイト全体の本文で自動リンクにするので、ここでは作っていない。
