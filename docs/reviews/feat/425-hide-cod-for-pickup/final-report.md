# dev-cycle 最終報告: feat/425-hide-cod-for-pickup
## 開発内容
- #425 / PR #434 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/434 / 店舗受け取りの注文で、代金引換(`cod`・`cod2`)と代引き手数料を出さない設定を追加(3.5.1)
- ユーザーの判断(2026-12-22): 設定にして全サイトで既定オフ、荷物が分かれるときは 1 つでも受け取りなら隠す、「店頭払いを受け取りのときだけ出す」は別の issue
- コミット: 413d1f7f(サーバー側)、e55932f0(設定画面・翻訳・E2E)、a34a978e(文書・画像)、ede146c1(R1-1)、7df60bd2(G1-1)、ほかは記録
- issue の対応案からの逸脱: ブロックの JavaScript は変えていない(ブロックはサーバーの一覧に無い決済方法を外すので、同じ条件の二重管理になる)。計画で承認済み
## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 1、Low 4、範囲外 1 | 1 | 5 |
| R2(APPROVE) | Low 1 | 1 | 0 |
## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Copilot | 0 | 0 | 0 | 収束 |
| G1 | Codex | 1 | 1 | 0 | 未収束 |
| G2 | Codex | 0 | 0 | 0 | 収束 |
### 修正した指摘
| ID | bot | 重大度 | 内容 | コミット | スレッド |
|---|---|---|---|---|---|
| G1-1 | Codex | High | プラグインの更新中に前の版のハンドラーと混ざると、代引きの手数料の計算で致命的エラーになる | 7df60bd2 | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/434#discussion_r5018659011 |
### 修正しなかった指摘
bot の指摘は無し。review-loop の Low 4 件と範囲外 1 件は `docs/review-backlog.md`
## 品質ゲート
- CI: fbace2ee で green
- `composer lint` green、`tests/Unit` 1,694 件 OK(7df60bd2、WooCommerce 11.2.1)。WooCommerce 11.3.1 は 1,693 件 OK(ede146c1)
- 見た目(e55932f0、日本語、幅 1440px。以後ビルドの差分なし): 変更前との差は追加した設定の段だけ。訳も表示
- E2E: `checkout-cod-local-pickup`・`checkout-classic` 8 件 OK(ede146c1)、設定画面と `checkout-blocks` を含む 42 件 OK(a34a978e)。7df60bd2(`method_exists()` の確認を足しただけ)では流し直していない
- WooCommerce Subscriptions 7.9.0 で、主カートと定期分の配送方法が違う注文の手数料と合計が一致(0c4e1cbb)
## 次にすること(人間の判断)
- マージ → `/post-merge` → `/release-bump add 434`
- 別の issue にするか: 「店頭払いを店舗受け取りのときだけ出す」設定、R1-X1(WooCommerce Subscriptions で、手数料無料設定金額を超えた定期分があると主カートの手数料の明細だけが消える。以前からの問題)
- 3.5.1 の公開後: KB 08 の再送、KB 07 の画像の撮り直し
