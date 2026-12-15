# dev-cycle 最終報告: fix/417-paidy-wizard-redirect-wp-cli

## 開発内容
- タスク: issue #417(WP-CLI 3.0 で、初回インストール後の Paidy のウィザードへの転送が `wp plugin` / `wp theme` を何も出さずに終わらせる)
- PR: #421 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/421(マイルストーン Version 3.5.0)
- 計画: `paidy_redirect_to_wizard()` の既存の早期 return に WP-CLI を足し、印を消す前に戻る。WP_CLI は WooCommerce 同梱の `Automattic\Jetpack\Constants::is_true()` で読む(woocommerce#71994 と同じ。テストで設定できる)。CLAUDE.md・AGENTS.md の規則に WP-CLI を足す
- コミット:
  - 7fb9a668 fix: keep the Paidy wizard redirect flag under WP-CLI
  - 11a6fb2d docs: note that WP-CLI keeps the Paidy wizard redirect flag
  - 79a6dbdd docs: record review-loop R1 for the WP-CLI redirect fix
  - (この記録) docs: record dev-cycle gate round 1 and final report
- 設計からの逸脱: なし。計画で決めたこと: woocommerce#71994 のもう半分(`wp_safe_redirect()` の戻り値で `exit`)は入れない。`maybe_schedule_resend()` は変えない。paidy-wc は別対応

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Low 4 | 0 | 4(R1-L1〜L4) |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Copilot | 0 | 0 | 0 | 収束 |
| G1 | Codex | 0 | 0 | 0 | 収束 |

### 修正した指摘
なし

### 修正しなかった指摘
なし(PR 上の未解決スレッド 0)

## 品質ゲート
- CI: 79a6dbdd の testing.yml(PR の 3 ジョブ)green
- 品質チェック: `composer lint` green、`composer test-local` 1620 件 OK、テストファイルの phpcs(WordPress)エラーなし
- ミューテーション: ガードを外すと `test_wp_cli_keeps_the_flag` が落ちる(9 件中 1 件 FAIL)
- 実機: wp-env の tests サイトで WP-CLI 3.0.1(sha512 確認済みの phar)。修正前は `wp plugin list` が出力なし・exit 0・印が消える。修正後は `wp plugin list`・`wp theme list` が一覧を出し、印が残る。確認の後、印と transient は消した
- 見た目: 対象外(表示に関わらない)

## 次にできること(人間の判断)
- マージ(GitHub 上で人間が行う)→ `/post-merge`。その後 bump PR #411 で `release-bump add 421`
- paidy-wc: 有効なストアでは paidy-wc の `paidy_redirect_to_wizard()`(paidy-wc.php:118)が先に定義されるので、この修正は効かない。paidy-wc 2.0.0 の同じ関数は要求の確認も注文の条件も無く、転送する要求で Paidy を有効にしてから `exit` する。WP-CLI 3.0 では `wp plugin activate paidy-wc` の次の `wp plugin` / `wp theme` が、Paidy を有効にしたうえで何も出さずに終わるはず(未確認)。paidy-wc 側の issue にするか判断が要る
- backlog の Low(R1-L1 版の明記、R1-L2 一般則の範囲、R1-L3 フォールバック、R1-L4 docblock)は必要なら別途
