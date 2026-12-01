# Approved supplier SMS — 2026-10-28

Operator supplied approved Aliyun template `SMS_512652179`.
Read-only QuerySmsTemplate confirmed status 1 (approved), type 1 (notification),
name 索克派通知供货商 and exact content:

> 您有新的供货订单，请登录索克派供货工作台查看并处理：https://sockspecs.cn/supplier

QuerySmsSign also confirmed the existing signature is approved. The template has
no variables. Private supplier_sms now has enabled=true, the approved template
code and template_params=[]. The existing adapter serializes this to `{}`;
OutId remains provider-only tracking metadata, not a message variable.

Local private staging updated first; the checked-in, credential-free operational
script `tools/operations/configure-supplier-sms.py` then verified approval again
and atomically updated the server's existing private JSON. Mode/ownership are
preserved. Backup: `/etc/sockspecs-cn/commerce/config.before-supplier-sms-20261028T043223Z.json`.
All settings outside those three supplier_sms fields were verified unchanged,
including login SMS, payments and credentials. No runtime code change or code
release was needed. No SMS sent and no queued notifications retried.

Local supplier-portal integration suite passed, including the approved fixed
payload with zero variables, signature and no changes to prices/order totals.
Production sms_ready=true verified after activation. No supplier workspace was
enabled at activation and no SMS event was queued. Actual supplier notifications
require an enabled supplier with a valid recipient phone configured in its private
supplier form, plus a paid eligible order. Account binding controls workspace
access independently. No supplier phone, membership or enable flag was changed.
