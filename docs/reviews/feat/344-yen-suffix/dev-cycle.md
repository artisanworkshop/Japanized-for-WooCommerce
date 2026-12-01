# dev-cycle 状態: feat/344-yen-suffix
- CI: あり
- 記録: docs/reviews/feat/344-yen-suffix/
- タスク: #344 日本円の金額を「1,000円」で表示する設定
- 開始: 2026-12-01
- 運用: auto-commit
- PR: #359 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/359
- 現在のステップ: 完了（PR #359 マージ済み）
- Copilot: 依頼 2 回 / 収束（G2 で新規指摘なし、Approval recommended。G1 の 1 件は誤検知で保留）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## 計画で決めたこと（承認 2026-12-01）
- WooCommerce の通貨プルダウンが「日本円 (円)」になるのは受け入れる（Issue の想定からの逸脱）
- フックは常に登録し、コールバックで設定と通貨を確かめる（Issue は「ON のときだけ登録」）
- JPY の店で JPY 以外の金額は `wc_price()` の経路だけ保存値の位置に戻す（accounting.js は既知の限界）
- 無効にした「通貨の位置」は `woocommerce_admin_settings_sanitize_option_woocommerce_currency_pos` で保存しない + `pre_update_option_` で書き込みを止める

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-01 | 1 | 計画承認 |
| 2026-12-01 | 2 | 実装コミット 3 件（ab3001c 機能、e3f2743 一般タブ、8267980 docs）。composer lint green、composer test-local 1284 件 green、新しいテスト + 翻訳 + 読み込みのテストを WooCommerce 11.3.1（`~/.cache/jp4wc-tests-wc113`）でも 58 件 green。保護 5 種（pre_update・sanitize・別通貨の位置の復元・読み出しフィルター・WC 設定の無効化）をそれぞれ外すとテストが落ちることを確認 |
| 2026-12-01 | 2 | 見た目: `wp-visual-diff` で OFF の /shop/・/product/jacket/・/cart/（1280）を main と比較 → 差なし（exit 0。wp-env に商品画像のファイルが無く両方で同じ画像が欠けるため `--allow-broken --allow-same-dom`）。ON をブラウザーで確認: 商品ページ「2,750円 消費税」、Cart ブロック「2,750円」・「250円 消費税を含む」、クラシックのチェックアウト（代引き手数料「550円」・合計「3,300円」）、WC の一般設定は通貨記号の位置が無効で保存値「左」と説明付き、通貨のプルダウン「日本円 (円) — JPY」、JP4WC 一般タブの新パネル、店舗通貨 USD で Notice が出て商品は「$2,750」。WC の一般設定をフォームから保存しても保存値 `left_space` のまま（OFF で `left_space` に戻る） |
| 2026-12-01 | 3 | review-loop R1: High 1・Medium 3 を修正（d33347a R1-1〜3、f4706fa R1-4）、Low 5・対象外 2 を backlog へ。R2: APPROVE（R1 指摘すべて解消、ミューテーション 3 件 CAUGHT、新規 R2-1 Low = docblock の食い違いを直した） |
| 2026-12-01 18:24 | 4 | upstream に push（58e088b、T=2026-12-01T09:24:35Z）、PR #359 作成 |
| 2026-12-01 18:25 | 5-6 | `request-gate-review.sh 359 --since 2026-12-01T09:24:35Z --request-codex --wait-ci` |
| 2026-12-01 18:36 | 7 | G1: CI green（3 行 + PHPCS）。Codex 指摘なし → 収束。Copilot 1 件（JSON に文字列が無い）は誤検知で保留。修正なし |
| 2026-12-01 18:37 | 6 | G2: `request-gate-review.sh 359 --since 2026-12-01T09:36:58Z --copilot-only --wait-ci`（c4f55d4、CI green） |
| 2026-12-01 18:50 | 7-8 | G2: Copilot 新規指摘なし（Approval recommended）→ 両 bot 収束。最終報告 |
| 2026-12-01 19:05 | 8 | 最終報告の後、E2E（admin-settings・admin-recommendations）10 件 green、Copilot の遅れたレビューなし（gate-threads status）。ブラウザーで見ていない確認項目を最終報告に追記 |
| 2026-12-01 19:05 | - | PR #359 マージ（squash b8a6df8）。post-merge: ブランチ削除（ローカル・upstream）、CLAUDE.md / AGENTS.md に蒸留 |
