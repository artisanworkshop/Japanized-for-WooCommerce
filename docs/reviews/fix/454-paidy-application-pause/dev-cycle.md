# dev-cycle 状態: fix/454-paidy-application-pause
- CI: あり
- 記録: docs/reviews/fix/454-paidy-application-pause/
- タスク: issue #454(仲介サーバーが復旧するまで、Paidy の申し込みウィザードを止める。すぐに戻せるようにする)
- 開始: 2026-12-28
- 指定: auto-commit
- PR: #455 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/455
- 現在のステップ: 完了(マージ待ち)
- Copilot: 依頼 1 回 / 収束(G1 で新規指摘なし)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## 判断(ユーザー、2026-12-27 / 2026-12-28)
1. 停止中の案内に、Paidy の加盟店申込ページ(https://paidy.com/merchant/)へのリンクを入れる
2. 切り替えはプラグインの中に持つ(サーバーからは配らない)
3. 計画の承認で確定: 停止中に新しくインストールしたストアでは、復旧後もウィザードは自動で開かない / 「もう一度送信してください」のお知らせは停止中は出さない / スクリーンショット 3 はカードの無い画面で撮り直す / 案内の文面

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-28 08:01 | 1 | 計画承認。ブランチ作成(de41f7e3 から) |
| 2026-12-28 | 2 | 実装 4 コミット(8de24466、1787020d、177f8d03、87c81356)。`composer lint` green、PHPUnit 1,799 件 green。止める条件を 1 つずつ外した 19 件はすべてテストが落ちた |
| 2026-12-28 | 2 | 既定値を `true` にして全体のテストを流すと、落ちるのは `test_applications_are_paused_by_default` の 1 件だけ(復旧の予行。元に戻した) |
| 2026-12-28 | 3 | review-loop R1: Medium 1 件・Low 5 件を修正(f3b8b57b、460b4266)、backlog 2 件。PHPUnit 1,800 件 green、修正のガードを外した 8 件もテストが落ちた |
| 2026-12-28 | 3 | review-loop R2: APPROVE。Low 3 件を修正(460b4266、fe689ce1)。PHPUnit 1,800 件 green |
| 2026-12-28 | 4 | push(89b2a334、T=2026-12-27T23:56:16Z)、PR #455 作成。復旧の手順の revert を作業用のクローンで試し、対象のファイルが main と一致した |
| 2026-12-28 | 5〜7 | CI green。ゲート G1: Copilot・Codex とも新規指摘なしで収束 |
| 2026-12-28 | 8 | 最終報告 |

## 見た目の確認(Step 2-5。f3b8b57b のコードのビルドで測った。後のコミットはドキュメントとテストだけ)
- 変更前(main)と変更後を、日本語の管理画面(tests サイト、幅 1280)で撮って比べた。管理画面なので `wp-visual-diff` の `measure.js` ではなく、ログインした Playwright で撮った
- ウィザードの審査中・承認・否決と、「支払方法設定」タブ: 管理バーの表示(撮るたびに変わる)のほかに差は無い
- ウィザードのステップ 0・1 と Paidy の設定画面: 停止中の案内が日本語で出る。設定画面には API キーの入力欄が出る
- E2E: `admin-paidy*` 42 件、`admin-settings*`・`admin-tab-suggestions`・`admin-recommendations` 29 件 green。tests サイトに Paidy の行は残っていない
