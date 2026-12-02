# dev-cycle 状態: feat/352-security-tab-pointers
- CI: あり
- 記録: docs/reviews/feat/352-security-tab-pointers/
- タスク: issue #352 [販促表示の刷新] T5 セキュリティタブに案内を添える（Version 3.4.0）
- オプション: auto-commit
- 開始: 2026-12-02
- PR: 未作成
- 現在のステップ: 3(review-loop)
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-02 | 1 | 計画承認。要判断事項は計画どおり: タブの下の 1 行は保存ボタンのあと・クレジットの前、msgid は `Security for WooCommerce`、提供元は行頭のラベル、screenshot-8 は撮り直さない、readme の Recommendations の節はこの PR で直す(changelog は bump PR) |
| 2026-12-02 | 2 | 実装コミット 4 件(PHP の `security_tab()` と findings の `suggestions` + 単体テスト、React・ビルド・翻訳(4 件追加 / 1 件差し替え。.mo の差はちょうどその分、JSON は settings の 1 本)、readme、E2E)。composer lint / test-local green(1,291 件)、lint-js は新しいファイルに指摘なし(GeneralSettings.js の既存の指摘は main と同じ)、E2E 27 件 green(suggestions 6 件 + feed-status・scan・recommendations) |
| 2026-12-02 | 2 | 見た目の確認(wp-env 8891、admin のロケールを ja にして 1280px・420px、終了後に戻した): V-04 の行の「直し方」のあとに 1 行、保存ボタンのあと・クレジットの前に 1 行。灰色の枠 + 提供元のラベルで、警告色なし。wp-visual-diff はログインが要る管理画面のため対象外 |
