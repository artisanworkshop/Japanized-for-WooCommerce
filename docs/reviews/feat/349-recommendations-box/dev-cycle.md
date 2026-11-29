# dev-cycle 状態: feat/349-recommendations-box
- CI: あり
- 記録: docs/reviews/feat/349-recommendations-box/
- タスク: issue #349 [販促表示の刷新] T2 設定画面に「おすすめ」枠を追加する（3.3.0、T1 #348 と同じリリース）
- オプション: auto-commit
- 開始: 2026-11-29
- PR: 未作成
- 現在のステップ: 4（push・PR 作成）
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-29 | 1 | 計画承認。タブの下の有料相談の枠（Woo Agency・calendar.google.com）はこの PR で削除する（ユーザー決定）。スクリーンショットは最後の UI の PR の後に撮る |
| 2026-11-29 | 2 | 実装コミット 5d87248（JP4WC_Recommendations・インストール時刻・REST・設定キー・アンインストール・単体テスト 33 件）、b7420fc（枠・トグル・相談の枠の削除・ビルド・翻訳 11 件追加 / 3 件削除。.mo の差はちょうどその分、JSON は settings の 1 本だけ）、3780c4e（readme の説明）、E2E のコミット。composer lint / test-local green（1196 件）、lint-js は新しいファイルに指摘なし（既存の指摘は main と同じ）。ミューテーション 17 件をすべて検出 |
| 2026-11-29 | 2 | E2E `admin-recommendations.spec.ts` 4 件 green（wp-env 8891、REST は page.route()） |
| 2026-11-29 | 2 | 見た目の確認（wp-env 8890、WP 7.1.5、Chrome）: admin のロケールを ja にして `pro` を 1280px・420px、一時的な mu-plugin で `omotegae` を 1280px。閉じる（ユーザーメタに保存、再読み込みでも出ない）、一般タブ下部のトグル、相談の枠が無いこと、ユーザーのロケール en_US で null。wp-visual-diff はログインが要る管理画面のため対象外。終了後にロケール・閉じた記録・mu-plugin・オプションを元に戻した |
| 2026-11-29 | 3 | review-loop R1: APPROVE（Critical/High なし）。Medium 2 件を修正: R1-1 注文判定のテストを HPOS でも実行 5c960ca、R1-2 枠を保存済みの値で出し分ける 4fe94cc。Low 6 件・対象外 1 件を backlog |
| 2026-11-29 | 3 | review-loop R2: APPROVE。R1-1・R1-2 はミューテーションで解消を確認。R2-1（Low、E2E のスタブが保存済みの設定を見ない）も R1-2 を固定するテストなので修正 a4c2852 |
