# dev-cycle 最終報告: feat/353-tab-pro-lines

## 開発内容
- タスク: #353 T6（エピック #347、Version 3.4.0）決済・配送タブに、使っている機能に合う JP4WC PRO の案内を 1 行ずつ添える。一般タブの郵便番号の PRO 案内は Pro が有効なときだけ隠す
- PR: #365 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/365（milestone Version 3.4.0）
- 承認された計画の要約
  - サーバー: `JP4WC_Recommendations::settings_tabs()` と `GET /jp4wc/v1/recommendations/tabs`（`manage_woocommerce`）。決済 = 代引き（COD、または COD2 のモジュールとゲートウェイの両方）が有効、配送 = 配送日か時間帯がオン、どちらも Pro 無効・`ja`・「おすすめを表示しない」がオフ。一般 = Pro 無効だけ。ゲートウェイは読み込まない
  - 画面: `Settings.js` が読み込み後と保存成功後に取得（保存済みの値に従う。古い応答は捨てる）、新しい `TabSuggestion.js`（セキュリティタブの 1 行と同じ形）をパネルの外に置く
  - 翻訳（新 3 件・旧 1 件削除）、readme の Recommendations の書き直し（Description 2,218 → 2,217 語）、changelog は #364 に `/release-bump add 365` で足す
- コミット

| sha | メッセージ |
|---|---|
| 7cc80363 | feat: tell the settings tabs which PRO pointers they may show (#353) |
| 97f63260 | feat: point to PRO features beside the COD and delivery settings (#353) |
| ce78414c | docs: describe the Payment and Shipment tab lines in the readme (#353) |
| 3f1e575d | test: cover the PRO pointers on the settings tabs end to end (#353) |
| d44c6da9 | fix: pin that the postal code notice survives a saved hide setting (#353) |
| 747c8665 | docs: record review rounds 1 and 2 of the settings tab PRO pointers (#353) |
| fe45d7e2 | test: read the malformed COD settings through a filter (#353) |
| b535e4c0 | docs: record dev-cycle gate round 1 (#353) |

- 設計ドキュメントからの逸脱: なし。PR で Shohei さんに確認してほしい点は、決済・配送の 1 行と「おすすめを表示しない」の説明の文言（PR 本文の「文言」）

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 2 / Low 1 | 2（d44c6da9） | R1-L1 |
| R2 | 新規なし（R1-1・R1-2 解消。R1-1 はミューテーションで確認） | 0 | R2-L1 |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束（"Didn't find any major issues"） |
| G1 | Copilot | 0 | 0 | 0 | 収束（"Approval recommended"、スレッド 0 件） |

依頼の前に、初回 push の CI が WC 10.2.2 / 10.6.2 で red（テストが `woocommerce_cod_settings` に文字列を書き、WooCommerce 10.x のゲートウェイ設定のリスナーが TypeError）。テストを `pre_option_` フィルターで読ませる形に直し（fe45d7e2）、green の後に依頼した（依頼回数には数えない）。

### 修正した指摘
なし（ゲートでの指摘 0 件）

### 修正しなかった指摘（PR 上で未解決のまま残してある）
なし

### backlog に送った指摘（review-loop）
| ID | 重大度 | 内容 |
|---|---|---|
| R1-L1 | Low | 一般タブの郵便番号の案内は、タブの答えを待つ間と読めないとき（404 など）にも出ない。コメントは「Pro が有効なときだけ隠す」としか書いていない |
| R2-L1 | Low | 配送の E2E の「時間帯もオンにして保存しても 1 行のまま」は、再取得の答えが画面に届く前に通りうる |

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/46989901185 green（fe45d7e2）
- 品質チェック: `composer lint` green、`composer test-local` green（1299 件、7445 assertions）、E2E（`admin-tab-suggestions` 7 件を含む設定画面の 29 件）green
- 見た目: 管理画面の React のため `wp-visual-diff` は対象外。tests サイトで決済・配送タブを撮影し、パネルの外の 1 行を目視確認

## 次にできること（人間の判断）
- 文言の確認（PR 本文の「文言」）
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`。蒸留では CLAUDE.md の「the postcode PRO notice of the General tab does not follow the setting yet」を今回の決定（Pro が有効なときだけ隠す）に合わせ、AGENTS.md に `TabSuggestion` のルール（#352 の行と同じ形）を足す
- `/release-bump add 365` で #364 に changelog の行を足す
