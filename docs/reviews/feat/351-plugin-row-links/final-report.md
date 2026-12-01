# dev-cycle 最終報告: feat/351-plugin-row-links

## 開発内容
- タスク: #351 T4 リンクの整理（プラグイン一覧の行リンク・UTM の統一・readme）、エピック #347
- PR: #358 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/358（2026-12-01 05:33 UTC マージ、スカッシュ 2fc558b）
- 計画（承認済み）: 本体ファイルの読み込み時に `plugin_action_links_<file>`（設定）と `plugin_row_meta`（ドキュメント・サポート・PRO 版）を登録。PRO 版は Pro 無効・`manage_woocommerce`・`ja`・おすすめオフ（7 日待ちなし、ネットワーク管理では出さない）で、`JP4WC_Recommendations` の読み込みを確かめてから。一般タブの Pro の案内と PHP 更新の案内に UTM。readme の Recommendations 節を実装に合わせる
- ユーザー決定: PRO 版の条件に `manage_woocommerce` を足し 7 日待ちなし、「ドキュメント」に GitHub Pages を足す
- コミット: b634863 UTM、50e4b39 行リンク、6312d72 readme、f43a957 readme（R1-1）、ee046d6 テスト（R1-2）、c4f88ee review-loop の記録
- 設計ドキュメントからの逸脱: なし

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 2（readme の条件、WooCommerce が無いときのガードのテスト） | 2 | Low 2・対象外 1 |
| R2 | APPROVE（R1 指摘すべて解消、ミューテーションで確認） | 0 | Low 1（R2-1） |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 0 | 0 | 0 | 収束（UI から手動で依頼） |

### 修正した指摘
なし（ゲートでの指摘なし）。

### 修正しなかった指摘（backlog）
| ID | 重大度 | 内容 |
|---|---|---|
| R1-L1 | Low | 「おすすめを表示しない」の説明が行の「PRO 版」を書いていない（3.4.0 でまとめて） |
| R1-L2 | Low | PHP 更新の案内のリンクに `rel="noopener noreferrer"` が無い |
| R1-X1 | Low | GitHub Pages の docs サイトに `exclude` が無く、レビュー記録もページになる |
| R2-1 | Low | WooCommerce のコードの走査が名前空間付きの名前を拾わない（docblock が広い） |

## 品質ゲート
- CI: PR の CI（testing.yml）green（c4f88ee）
- 品質チェック: `composer lint` OK、`composer test-local` 1268 件 OK、E2E admin-settings 5 件 OK、wp-env で WooCommerce 無しの行リンクを実測
- 見た目: 対象外（管理画面のリンクのみ）

## 次にできること
- 3.3.0 の bump PR で `/release-bump add 358`（changelog: Added - "Settings", "PRO version", "Documentation" and "Support" links in the plugin's row on the Plugins screen.）
- 次のタスク: #344（円の表示設定）
