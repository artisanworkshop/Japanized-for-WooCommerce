# Japanized for WooCommerce ドキュメント

Japanized for WooCommerce（WooCommerce for Japan）は、WooCommerce を日本環境でより使いやすくするための WordPress プラグインです。[Shohei Tanaka](https://github.com/shoheitanaka) が開発し、[WordPress.org にて無償公開](https://ja.wordpress.org/plugins/woocommerce-for-japan/)しています。

> **バージョン**: 2.9.0 | **PHP**: 8.3+ | **WordPress**: 6.7+ | **WooCommerce**: 8.0+

---

## プラグインについて

WooCommerce は個人情報を取り扱うネットショップで利用するものです。このプラグインは最新バージョンへの対応を主眼とし、古いバージョンへの後方互換には重きを置いていません。常に WordPress・WooCommerce・プラグインを最新の状態に保ってご利用ください。

オープンソースソフトウェアとして提供していますので、利用における一切の責任は負いません。アップデートの際はステージングサイトで動作確認を行ってください。

---

## ドキュメント目次

### 基本

- [インストール・はじめに](getting-started.md)

### 住所・フォーム

- [住所フィールド・読み仮名・郵便番号自動入力](address-fields.md)
- [金額の表示（「1,000円」表記）](price-display.md)

### 配送

- [配送日時指定](delivery.md)

### 支払い方法

- [銀行振込](payment-bank.md)
- [郵便局振込](payment-postoffice.md)
- [店頭払い](payment-atstore.md)
- [代引き・代引き手数料](payment-cod.md)
- [Paidy 決済](payment-paidy.md)

### その他の機能

- [特定商取引法表記](law.md)
- [アフィリエイト連携](affiliate.md)

### 開発・コントリビュート

- [テスト手順（PHPCS / PHPUnit / Playwright E2E）](testing.md)

---

## 実装機能一覧

| カテゴリ | 機能 |
|----------|------|
| 住所フォーム | 読み仮名（ふりがな）フィールド、敬称（様）、郵便番号→住所自動入力 |
| 金額の表示 | 日本円の金額を「1,000円」の形で表示 |
| 配送 | 配送日時指定、配送不可曜日・祝日設定、時間帯指定 |
| 支払い | 銀行振込、郵便局振込、店頭払い、代引き（手数料対応）、Paidy 後払い |
| 法令対応 | 特定商取引法表記ショートコード |
| アフィリエイト | A8.net、Felmat（フェルマ） |
| その他 | 送料無料時の他送料方法非表示、仮想商品の不要フィールド非表示、WooCommerce Subscriptions 対応 |

---

## サポート・貢献

- [GitHub リポジトリ](https://github.com/shoheitanaka/woocommerce-for-japan)
- [WordPress.org サポートフォーラム](https://wordpress.org/support/plugin/woocommerce-for-japan/)
- バグ報告・機能要望は GitHub Issues または Pull Request にてお願いします。
