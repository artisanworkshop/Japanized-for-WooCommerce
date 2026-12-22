# dev-cycle 最終報告: fix/429-cod-fee-tax-disabled

## 開発内容
- タスク: #429 税計算を無効にしたストアで、税込の代引き手数料が入力した額より少なくなる(milestone 3.5.1。#424 の backlog R1-X1 と R1-L6 のテスト 2 件)
- PR: #432 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/432(`auto-commit`)
- 計画の要約: `JP4WC_COD_Fee::jp4wc_calculate_order_totals()` の税の差し引きと、フィルター `jp4wc_cod_fee_tax_class` による計算し直しを、どちらも `wc_tax_enabled()` のときだけにする(1 つのフラグ)。VAT 免除のお客様は今のまま(WooCommerce が税込の商品価格から税を引くのと同じ)。テスト 5 件を追加
- コミット:

| sha | メッセージ |
|---|---|
| 16a4748a | fix: charge a tax-included COD fee as entered while taxes are disabled |
| 7ca316e9 | docs: record dev-cycle implementation for #429 |
| 17164121 | docs: say why a VAT-exempt customer still has the COD fee tax taken out |
| 16c593d0 | docs: record review-loop R1 for #429 |
| eccd2a8b | docs: record review-loop R2 for #429 |
| b8840a53 | docs: record dev-cycle gate round 1 |

- 設計ドキュメントからの逸脱: なし
- 請求額が変わる店舗: 税計算を無効にして手数料を「税込」にしている店舗は、お客様の払う手数料が入力した額になる(330 円なら 300 → 330 円)

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Critical/High/Medium 0、Low 6 | 5(差分が書いた文言・テストの Low。17164121) | 1(R1-L5: フィルター `wc_tax_enabled` を通るテストが無い) |
| R2 | 新規 0 | 0 | 0 |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Copilot | 0(レビュー 2 件とも Approval recommended) | 0 | 0 | 収束 |
| G1 | Codex | 0(Didn't find any major issues) | 0 | 0 | 収束 |

### 修正した指摘
なし

### 修正しなかった指摘(PR 上で未解決のまま残してある)
なし

## 品質ゲート
- CI: Testing https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/50945344418 green(eccd2a8b。PHP 8.3 / WP 6.7 / WC 10.2.2、PHP 8.4 / WP 6.9 / WC 10.6.2、PHP 8.5 / WP latest / WC latest、PHPCS)
- 品質チェック: `composer lint` green、テストファイルの phpcs 0 件、`composer test-local` 1,656 件 OK(WooCommerce 11.2.1、最後にコードを変えた 17164121)
- 修正前のコードで新しいテスト 2 件が失敗(300 円 / 306 円)。一時的な変異 5 種を、それぞれ狙ったテストが捕まえた
- 見た目: 対象外(文言・マークアップ・JS・翻訳の変更なし。PHP の計算のみ)

## 次にできること(人間の判断)
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`
  - CLAUDE.md の COD fee tax class の項に「差し引くのは `wc_tax_enabled()` のときだけ。VAT 免除は判断のうえで差し引きを残す」を足し、AGENTS.md にも短いルールを置く
- マージ後に #427(release/3.5.1)で `release-bump add 432`。変更履歴に、税計算を無効にした店舗では手数料が入力した額(300 → 330 円)になることをはっきり書く
- 3.5.1 の残り: #425、#430

## 最終報告の後の修正(ユーザー判断 2026-12-22)
- 差し引きのコメント(R1-L2 で足したもの)が、VAT 免除のお客様の差し引きを「商品価格と同じ」と条件なしで書いていた。成り立つのは拠点の住所で税を計算する場合だけ(手数料はお客様の税率、商品は拠点の税率を戻す)。コメントを限定し、住所で計算する場合の差を backlog(R1-L1 補足)に記録した。本番のコードの動きは変わらない
- 品質チェック: `composer lint` green、`JP4WC_COD_Fee_Tax_Class_Test` 27 件 OK
