# dev-cycle 状態: feat/354-recommend-more-items
- CI: あり
- 記録: docs/reviews/feat/354-recommend-more-items/
- タスク: #354 T7 「おすすめ」枠に Token Expiry Notifier・Japanized Documents・相談の案内を追加する
- 開始: 2026-12-03
- PR: #366 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/366
- 現在のステップ: 8(完了)
- Copilot: 依頼 3 回 / 上限(G1 2 件・G2 本文 1 件・G3 本文 1 件、すべて保留。修正が要るものは無し)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)
- オプション: auto-commit

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-03 | 0 | 起動チェック: main クリーン、.nvmrc なし、wp-env 起動中(8890 / 8891)。TEN の判定名を saai-ten4wc v1.0.0・v0.9.14 で、V1/V2 の定数名を wcpdf-jp-v1 1.1.0・wcpdf-jp-v2 2.0.0 の origin/main で確認。リンク先 3 つとも 200 |
| 2026-12-03 | 1 | 計画承認(TEN は `SAAI_TEN4WC_VERSION`、ssec-ten4wc は数えない。英語の原文は計画の表。readme の Recommendations 節は純減) |
| 2026-12-03 | 2 | 実装コミット 32694b5f(PHP・JS・ビルド・翻訳 7 件・readme)、2de497b8(PHPUnit・E2E)。`composer lint` / テストファイルの phpcs / lint-js クリーン、`composer test-local` 1,319 件 OK。条件を崩す 3 通り(`6 <=`、TEN の否定を外す、V1 の否定を外す)でそれぞれ別のテストが落ちることを確認して戻した。readme の Description 2,217 → 2,212 語。`make-json` は settings.js の JSON だけを書き換え |
| 2026-12-03 | 2 | E2E `admin-recommendations.spec.ts` 6 件 OK(tests サイト 8891)。見た目: tests サイトで admin のロケールを一時的に ja にし、GET を stub して 3 案を 1280px・420px で撮影、表示を目で確認(終了後にロケールのメタを削除して元に戻した)。420px でタブの縦書きのラベルが箱の下端に食い込むのは既存の `pro` でも同じ(既存の崩れ、今回の範囲外)。管理画面はログインが要るので wp-visual-diff は対象外 |
| 2026-12-03 | 3 | review-loop: R1 Medium 2(R1-1 readme の「sold on」、R1-2 判定名の固定)を 9b7f25a5・9d403f27 で修正、Low 2・範囲外 1 を backlog へ。R2 APPROVE(独立サブエージェントの検証と一致)。記録 8a932059 |
| 2026-12-03 14:44 | 4 | upstream へ初回 push(T=2026-12-03T05:44:03Z、HEAD 8a932059)、PR #366 作成(milestone Version 3.4.0) |
| 2026-12-03 14:55 | 6-7 | CI green の後に依頼(Codex は `@codex review`、Copilot は登録確認済み)。G1: Codex 0 件(収束)、Copilot 2 件(G1-1 スクリーンショット: 誤検知で保留、G1-2 V2 の販売状況: リリース前の確認で保留)。修正なし |
| 2026-12-03 15:21 | 7 | G1 の記録 dc278a5c を push(T=2026-12-03T05:56:42Z)、G1-1 に保留の返信、サマリコメント。CI green の後に Copilot へ G2 を依頼。G2: 新規スレッド 0、本文 1 件(G2-1 翻訳ファイルの実行時の確認: 確認済みで保留)。修正なし |
| 2026-12-03 15:33 | 7 | G2 の記録 7d0a0e32 を push(T=2026-12-03T06:22:17Z)、サマリコメント。CI green の後に Copilot へ G3 を依頼。G3: 新規スレッド 0、本文 1 件(G3-1 ボタンの訳が JSON に無い: 誤検知で保留)。3 回目なので再依頼しない |
| 2026-12-03 | 8 | 最終報告(final-report.md) |
