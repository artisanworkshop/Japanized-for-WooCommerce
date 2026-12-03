# dev-cycle 最終報告: feat/354-recommend-more-items

## 開発内容
- タスク: #354 T7 「おすすめ」枠に Token Expiry Notifier・Japanized Documents・相談の案内を追加する(エピック #347、Version 3.4.0)
- PR: #366 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366
- 承認された計画: `JP4WC_Recommendations::items()` の `pro`・`omotegae` の後に `ten`(WooCommerce Subscriptions あり・`SAAI_TEN4WC_VERSION` なし)、`docs`(親 6.x・WordPress 7.0+・WooCommerce 10.0+・V1/V2 なし)、`consult`(過去 30 日の支払い済み注文)。他のプラグインと版の読み取りは `environment()` にまとめ、テストは読み取りを 1 つずつ差し替える。`Recommendation.js` の文言、翻訳 7 件、readme の Recommendations を純減で修正。旧 ssec-ten4wc は数えない
- コミット
  - 32694b5f feat: suggest Token Expiry Notifier, Japanized Documents and a consultation in the Recommended box
  - 2de497b8 test: cover the three new items of the Recommended box
  - 9b7f25a5 fix: say the Recommended box links to the author's sites, not that it sells there(R1-1)
  - 9d403f27 test: pin the names the Recommended box reads from other plugins(R1-2)
  - 8a932059 docs: record review-loop R1 and R2 for the new recommended items
  - dc278a5c docs: record dev-cycle gate round 1
  - 7d0a0e32 docs: record dev-cycle gate round 2
  - (この報告と G3 の記録)
- 設計ドキュメントからの逸脱: なし

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 2 / Low 2 / 範囲外 1 | 2(R1-1 readme の「sold on」、R1-2 判定名の固定) | R1-L1、R1-L2、R1-X1 |
| R2 | 新規なし(R1-1・R1-2 解消): APPROVE | 0 | — |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 2 | 0 | 2 | 未収束 |
| G2 | Copilot | 1(本文) | 0 | 1 | 未収束 |
| G3 | Copilot | 1(本文) | 0 | 1 | 上限 |

### 修正した指摘
なし(ゲートで修正が要る指摘は出なかった)

### 修正しなかった指摘(PR 上で未解決のまま残してある)
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G1-1 | Copilot | Low | 誤検知: スクリーンショットは「おすすめ」枠を出さずに撮る決まり(#361)なので写らず、キャプションも変わらない | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366#discussion_r4780458896 |
| G1-2 | Copilot | Low | リリース前の確認(V2 の商品ページが販売中か)。PR 本文に未チェックで残してある | レビュー本文 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366#pullrequestreview-6164324801 |
| G2-1 | Copilot | Low | 確認済み: 同梱の翻訳ファイルの実行時の動き(日本語の撮影、`.mo` の作り直し一致) | レビュー本文 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366#pullrequestreview-6164601464 |
| G3-1 | Copilot | Low | 誤検知: ボタンの文脈付きの訳は JSON にあり、撮影でも日本語で出た | レビュー本文 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366#pullrequestreview-6164715573 |

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/47049852089 green(7d0a0e32。8a932059・dc278a5c も green)
- 品質チェック: `composer lint` クリーン、`composer test-local` 1,320 件 OK、E2E `admin-recommendations.spec.ts` 6 件 OK(ローカル)
- 見た目: tests サイトで admin のロケールを `ja` にし、3 案を 1280px・420px で撮って確認(`wp-visual-diff` は管理画面のため対象外)。420px でタブのラベルが枠に食い込むのは既存(backlog R1-X1)

## 次にできること(人間の判断)
- 日本語・英語の文言の確認(PR 本文の「文言」)
- タグの前に `docs` のリンク先(wcpdf-jp-v2 の商品ページ)が販売中であることを確認する。販売前なら、この PR を含む版のタグを打たない
- 保留分の修正が要れば: `/dev-cycle fix G1-1` など、または `/fix-copilot-review 366`
- マージ(GitHub 上で人間が行う)→ `/post-merge` → `/release-bump add 366`(issue の changelog の行を #364 に足す)
