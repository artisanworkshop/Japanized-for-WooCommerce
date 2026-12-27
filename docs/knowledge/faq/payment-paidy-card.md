---
type: faq
slug: jp4wc-paidy-card
title: 「Paidy のあと払いを導入できます」のカードを消すには、どうすればよいですか？
category: jp4wc-payment
order: 30
products: [1848]
source: readme.txt (Recommendations, Changelog 3.3.0), src/js/jp4wc/admin/settings/components/PaidyCard.js
---

バージョン 3.6.1 からは、このプラグインからの Paidy の申し込みを一時停止しているため、カードは出ません。

バージョン 3.6.0 までと、申し込みを再開した後は、カードの「今後表示しない」をクリックすると、もう出ません。「あとで」をクリックすると、しばらく出なくなります（180 日以上たった後のアップデートで、最近 30 日に支払い済みの注文があれば、もう一度だけ出ます）。

Paidy を有効にしたときや、Paidy に申し込んだときも出なくなります。「一般設定」タブの「おすすめを表示しない」では止まりません。
