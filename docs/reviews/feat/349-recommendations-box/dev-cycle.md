# dev-cycle 状態: feat/349-recommendations-box
- CI: あり
- 記録: docs/reviews/feat/349-recommendations-box/
- タスク: issue #349 [販促表示の刷新] T2 設定画面に「おすすめ」枠を追加する（3.3.0、T1 #348 と同じリリース）
- オプション: auto-commit
- 開始: 2026-11-29
- PR: #356 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/356
- 現在のステップ: 完了
- Copilot: 依頼 2 回 / 収束（G2 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-29 | 1 | 計画承認。タブの下の有料相談の枠（Woo Agency・calendar.google.com）はこの PR で削除する（ユーザー決定）。スクリーンショットは最後の UI の PR の後に撮る |
| 2026-11-29 | 2 | 実装コミット 5d87248（JP4WC_Recommendations・インストール時刻・REST・設定キー・アンインストール・単体テスト 33 件）、b7420fc（枠・トグル・相談の枠の削除・ビルド・翻訳 11 件追加 / 3 件削除。.mo の差はちょうどその分、JSON は settings の 1 本だけ）、3780c4e（readme の説明）、E2E のコミット。composer lint / test-local green（1196 件）、lint-js は新しいファイルに指摘なし（既存の指摘は main と同じ）。ミューテーション 17 件をすべて検出 |
| 2026-11-29 | 2 | E2E `admin-recommendations.spec.ts` 4 件 green（wp-env 8891、REST は page.route()） |
| 2026-11-29 | 2 | 見た目の確認（wp-env 8890、WP 7.1.5、Chrome）: admin のロケールを ja にして `pro` を 1280px・420px、一時的な mu-plugin で `omotegae` を 1280px。閉じる（ユーザーメタに保存、再読み込みでも出ない）、一般タブ下部のトグル、相談の枠が無いこと、ユーザーのロケール en_US で null。wp-visual-diff はログインが要る管理画面のため対象外。終了後にロケール・閉じた記録・mu-plugin・オプションを元に戻した |
| 2026-11-29 | 3 | review-loop R1: APPROVE（Critical/High なし）。Medium 2 件を修正: R1-1 注文判定のテストを HPOS でも実行 5c960ca、R1-2 枠を保存済みの値で出し分ける 4fe94cc。Low 6 件・対象外 1 件を backlog |
| 2026-11-29 | 3 | review-loop R2: APPROVE。R1-1・R1-2 はミューテーションで解消を確認。R2-1（Low、E2E のスタブが保存済みの設定を見ない）も R1-2 を固定するテストなので修正 a4c2852 |
| 2026-11-29 18:50 | 4 | upstream に push（fd70c93、T=2026-11-29T09:50:12Z）、PR #356 作成（マイルストーン Version 3.3.0） |
| 2026-11-29 18:53 | 6 | G1: CI green（fd70c93）の後に Copilot と Codex（@codex review）へ依頼 |
| 2026-11-29 19:00 | 7 | G1: Codex は指摘なし（収束）。Copilot はスレッドなし、本文は Approval recommended だが要約に 1 文（設定の読み込み失敗で枠が出る）→ G1-1 として誤検知で保留（サーバーが保存済みの設定を読む）。修正なし。Copilot は未収束なので G2 へ |
| 2026-11-29 19:05 | 6 | G2: f18b808（docs だけの push。CI の対象外）で Copilot にだけ依頼 |
| 2026-11-29 19:11 | 7 | G2: Copilot は Approval recommended、指摘なし → 収束。両 bot 収束 |
| 2026-11-29 | 8 | 最終報告 |
