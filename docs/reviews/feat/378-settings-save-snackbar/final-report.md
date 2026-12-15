# dev-cycle 最終報告: feat/378-settings-save-snackbar

## 開発内容
- タスク: issue #378『JP4WC 設定』の保存の通知がページの上で 3 秒で消え、下の『設定を保存』から見えない
- PR #416 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/416(milestone Version 3.5.0)
- 承認された計画(ユーザーの判断 2026-12-15):
  - 成功 → 画面下のスナックバー(WordPress の Snackbar のタイマーで消える)
  - 保存の失敗 → 同じ場所で × で閉じるまで残す
  - 読み込みの失敗 → タブの上の Notice のまま
  - 同梱の日本語訳 → 「設定を保存しました。」
- コミット:
  - c765c2d4 feat: show the settings save result at the bottom of the screen
  - e134babb fix(i18n): end the bundled Japanese save message with a full stop
  - 3fe87969 test(e2e): pin where the settings save result shows
  - 899b1b1f fix: read out a failed save at once, and keep a load failure until a save(R1-1・L3・L4)
  - 94b18954 fix: place the save result beside the admin menu on RTL screens too(R1-2・L1)
  - d2755725 test(e2e): save with the button level with the result(R1-3・R1-1・L1・L2)
  - fd028e74 docs: say the save button stays clear only on left-to-right screens(R2-1)
  - 記録: 5731bd0f(R1)・c44aa5db(R2)・650cb93e(G1)・この報告
- 設計ドキュメントからの逸脱(PR 本文に記載): 保存の失敗も同じ場所に出す(issue は成功のみ)、訳を「設定を保存しました。」に(issue は句点のみ)。どちらもユーザーの判断

### changelog の文面(`release-bump add 416` 用、PR 本文と同じ)
- Changed: The JP4WC settings screen shows the result of a save at the bottom of the screen, where the Save Settings button is, instead of for 3 seconds at the top of the page; a failed save stays until it is closed (#378)
- Fixed: The bundled Japanese translation of the save message ends with 「。」(#378)

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 3、Low 5、対象外 4 | Medium 3 + Low 4(同じ箇所) | 対象外 4(R1-X1〜X4)+ Low 1(R1-L5) |
| R2 | Low 2(APPROVE) | 1(R2-1) | 1(R2-2) |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 1(本文のみ) | 0 | 1 | 未収束 |
| G2 | Copilot | 0(G1-1 の繰り返しのみ) | 0 | 0 | 収束 |

G2 の後、両方の `T`(00:59:54Z・01:12:38Z)で `gate-threads.sh status` を取り直し、遅れて届いたレビューが無いことを確かめた。サマリコメントは G1・G2 とも投稿済み。

### 修正した指摘
なし(ゲートでの修正なし)

### 修正しなかった指摘
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G1-1 | Copilot | Medium | JP4WC PRO の E2E(`tests/e2e/settings.spec.js`・`scheduled-update.spec.js`)と `.claude/rules/tests.md` が、保存の完了を `.components-notice` の "Settings saved successfully" で待っている(R1-X1 と同じ)。直す場所は jp4wc-pro で、この PR の範囲外。PR 本文「JP4WC PRO への影響」に記載 | レビュー本文のみ(https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/416#pullrequestreview-6342416252) |

## 品質ゲート
- CI: green(Testing、c44aa5db・650cb93e。https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/49434236852)
- 品質チェック: `composer lint` green、`composer test-local` 1,577 件 OK(R1 の修正の後、設定のビルドを読むテスト 240 件を再実行して OK)
- E2E(CI では走らない): 最終のビルド(HEAD と一致)で、新規 8 件と既存の設定画面 61 件を合わせて 69/69。ミューテーション 5 件をすべて捕捉
- 見た目: wp-visual-diff は対象外(保存後の一時的な表示で、フロントのページでもない)
  - 日本語の dev サイトで撮影して目視した(R1 の修正の後に撮り直した)
  - 『特定商取引法』タブの 1280px(最下部・先頭・失敗・メニューの折りたたみ)、900px、700px
  - どれも管理メニューの右に出て、『設定を保存』に重ならない
- RTL: 実際の画面では確かめていない(RTL のロケールの環境が無い)。R1-2 の重なりも修正も、ソースと CSS の仕様からの判断。ビルドした CSS は LTR・RTL とも論理プロパティだけになっている

## 次にできること(人間の判断)
- **JP4WC PRO の E2E**(G1-1 / R1-X1): 3.5.0 の公開前に、jp4wc-pro で保存の完了の待ち方を直す。ロケーターを `.components-notice, .components-snackbar`(または `.jp4wc-settings-snackbars .components-snackbar`)で通る形にし、`.claude/rules/tests.md:57` も直す。PRO の issue を起票するかどうかの判断
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`、bump PR #411 に `release-bump add 416`
  - changelog は 4,865 / 5,000 語なので、2 行を足す前に古いブロックの移動が要る
- タグの後: translate.wordpress.org(stable・dev)の "Settings saved successfully." を「設定を保存しました。」に直す(今は「…ました.」)
- backlog の残り: R1-X2(`settings-rtl.css` の登録、RTL のフッター)、R1-X3、R1-X4、R1-L5、R2-2
