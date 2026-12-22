# dev-cycle 状態: fix/430-cod-fee-not-required
- CI: あり
- 記録: docs/reviews/fix/430-cod-fee-not-required/
- タスク: #430 代引き手数料の税区分「Not Required」を選んでも標準税率がかかる(+ backlog R1-X3・R1-L4・R1-L6 のフック経由のテスト)
- 開始: 2026-12-22
- 引数: auto-commit
- PR: #433 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/433
- 現在のステップ: 完了
- Copilot: 依頼 1 回 / 収束
- Codex: 依頼 1 回 / 収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-22 | 1 | 計画承認。ユーザー判断: JP4WC 設定の「不要」は、代金引換に保存されているときだけ選択肢に出す |
| 2026-12-22 | 2 | 実装 4be16a54。品質チェック: `composer lint` green、`tests/Unit` 全 70 ファイル 1,670 件 OK(WC 11.2.1。環境と DB を分けた 4 分割の並列実行)。一時的な変異 10 種を、それぞれ狙ったテストが捕まえた。途中で、店舗が `not-required` というスラッグの区分を作っている場合に税なしと区別できない穴をテストが見つけ、`is_not_required()` にまとめて直した |
| 2026-12-22 | 2-5 | 見た目(4be16a54、日本語、WC 11.3.2 / WP 7.2)。`not-required` を保存した店舗の JP4WC 設定: 変更前は「スタンダード」、変更後は「不要」を選んで表示。「スタンダード」に変えて保存すると 2 つの行が `''` になり、開き直すと「不要」は出ない。定期購入対応代金引換の画面で WooCommerce に無い値: 変更前は「不要」、変更後は「スタンダード」。`admin-settings.spec.ts` 8 件 OK。テストサイトの設定は元に戻した |
| 2026-12-22 | 3 | review-loop R1 で APPROVE(Medium 以上 0 件、Low 4・対象外 2)。文言とテストを d22ee82f で直し、R1-L1 は backlog。画面の動作は変わらず(JS はコメントだけでビルドの差分なし)、4be16a54 の測定が最終のビルドの結果 |
| 2026-12-22 | 4 | push(7ffdd26f、T=2026-12-22T06:09:57Z)、PR #433 作成 |
| 2026-12-22 | 6-7 | CI green。G1: Copilot・Codex とも新規 0 件で収束 |
| 2026-12-22 | - | ユーザーの依頼で WooCommerce 11.4.1 / WordPress 7.2 でも確認(全テスト・購入 3 通り・2 画面) |
