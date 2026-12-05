---
type: faq
slug: jp4wc-xmlrpc-jetpack
title: XML-RPC を無効にしても、Jetpack は動きますか？
category: jp4wc-security
order: 50
products: [1848]
source: readme.txt (Security Check), src/js/jp4wc/admin/settings/components/SecuritySettings.js
---

はい。Jetpack は独自の署名で確かめるので、「XML-RPC を無効化」を ON にしても動きます。

WordPress のモバイルアプリ、オフラインのエディター、XML-RPC でログインする外部のサービスは、そのメソッドを「許可するメソッド」に入れないと止まります。無効にする前に、「XML-RPC の利用状況（直近 30 日）」で、使われているメソッドを確かめてください。詳しくは[ユーザー名・REST API・ファイル編集・XML-RPC を守る](/kb/jp4wc-security-hardening/)をご覧ください。
