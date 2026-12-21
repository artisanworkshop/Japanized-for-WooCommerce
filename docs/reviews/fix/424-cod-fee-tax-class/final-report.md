# dev-cycle 最終報告: fix/424-cod-fee-tax-class

## 開発内容
- タスク: #424 代引き手数料の『税区分』を WooCommerce の税区分に合わせる(マイルストーン 3.5.1)
- PR: #428 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/428
- 承認された計画の要約:
  - 設定画面の選択肢を WooCommerce の区分から作る。
  - 税込の手数料から、手数料にかかる区分の税率で税を戻す。
  - 決済設定画面は、select の値だけを保存する(`sanitize_text_field()` をやめる)。
  - 読む順序は今のまま(決済設定画面が先)にし、設定画面は効いている区分を表示し、両方に書く。
  - WooCommerce に無い区分は置き換えず、標準税率のままにする。
- コミット:
  | sha | メッセージ |
  |---|---|
  | 0ca2826f | fix: charge the COD fee at the tax class it is set to |
  | e631de73 | fix: offer WooCommerce's own tax classes for the COD fee |
  | 44f61fcd | docs: describe the COD fee tax class choices in the knowledge base |
  | a6382f8d | fix: keep the COD fee tax class as saved across both screens(R1-1〜R1-4) |
  | a20e8fb2 | docs: record review-loop round 1 for #424 |
  | cdedca7f | docs: describe the COD fee tax class the filter gets(R2-2) |
  | a05d66bd | docs: record review-loop round 2 for #424 |
  | 899a6f71 | docs: record dev-cycle gate round 1 |
  | 42e8e480 | docs: record dev-cycle gate round 2 |
  | (このコミット) | docs: record dev-cycle final report |
- 設計ドキュメントからの逸脱・要判断事項(PR 本文にも記載):
  - 税込の手数料から戻す税率を、基本の税率から、お客様にかかる税率に変えた(計画で承認済み、R1-L1)。拠点と税率の違う住所のお客様は支払額が変わる(例: 300 円 → 330 円)。
  - `jp4wc_get_fee_tax_classes()` のキーが、WooCommerce が保存したスラッグになった。
  - `jp4wc_cod_fee_tax_class` で区分を変える税込のサイトは、手数料の合計が変わる(例: 324 円 → 330 円)。

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 4・Low 6・対象外 4 | Medium 4(R1-L2・R1-L5 も同時に直った) | 7(R1-L1 は逸脱の節と変更履歴へ) |
| R2 | Low 2(APPROVE) | 1(R2-2) | 1(R2-1 を R1-L4 に追記) |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 2(レビュー本文) | 0 | 2 | 未収束 |
| G2 | Copilot | 0(本文は既出の点だけ) | 0 | 0 | 収束 |

### 修正した指摘
なし(ゲートで出た指摘は、どちらも保留)。

### 修正しなかった指摘
スレッドが無いので、PR 上には未解決のスレッドとしては残っていない。理由は G1 のサマリコメントに書いた。
| ID | bot | 重大度 | 理由 | 場所 |
|---|---|---|---|---|
| G1-1 | Copilot | Low | 複合税率・VAT 免除・更新の確認。VAT 免除は前からの挙動(backlog R1-X1)、複合税率は R1 で式で確かめ、テストが無い件は backlog R1-L6 | [レビュー本文](https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/428#pullrequestreview-6439560731) |
| G1-2 | Copilot | Low | 誤検知。WooCommerce が受け付ける名前・スラッグと、`get_registered_tax_class()` が受け付ける値は同じ `get_tax_rate_classes()` から作られる。前に区分どおりにかかっていた値は今も同じ | 同上 |

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/50794753756 green(PR の 3 ジョブ。リリース前に full matrix)
- 品質チェック: `composer lint` green、`composer test-local` 1651 件 green。ミューテーションは、実装の後に 9 か所、R2 で 7 か所、すべて捕捉
- 見た目: 対象外(選択肢の中身だけが変わる。wp-env の開発サイトで、「軽減税」が選べて、保存・再読み込みしても残ることをスクリーンショットで確かめた)

## 次にできること(人間の判断)
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`
- #427 で `release-bump add`。変更履歴に書くこと:
  - 「軽減税率」「非課税」を選んでいた店舗には、選び直してもらうよう案内する。
  - お客様の税率で戻すこと。
  - フィルターを使うサイトで合計が変わること。
- 3.5.1 のリリースの後:
  - KB 08 を wc4jp-pro.work に送り直す。
  - translate.wordpress.org の訳を確かめる(使わなくなった「Reduced rate」「Zero rate」)。
- backlog(2026-12-21 の行)を issue にするかの判断。特に次の 2 件:
  - R1-X1: 税を無効にしたストア・VAT 免除でも、税を戻す。
  - R1-X2: 「Not Required」が標準税率になる。
