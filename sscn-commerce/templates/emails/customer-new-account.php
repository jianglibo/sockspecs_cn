<?php
defined('ABSPATH') || exit;
do_action('woocommerce_email_header', $email_heading, $email);
?>
<p>感谢注册索克派。</p>
<?php if ($password_generated && $set_password_url) : ?>
<p>请点击下面的链接设置登录密码，完成账户注册。链接有效期为24小时。</p>
<p><a href="<?php echo esc_url($set_password_url); ?>">设置密码，完成注册</a></p>
<p><strong>如果收件箱里没有，请检查垃圾邮件（Spam／Junk）文件夹。</strong></p>
<p>链接已过期？<a href="<?php echo esc_url(\SockSpecsCN\Registration\resend_url()); ?>">重新发送注册邮件</a>。</p>
<?php else : ?>
<p>您可以在<a href="<?php echo esc_url(wc_get_page_permalink('myaccount')); ?>">账户页面</a>查看订单。</p>
<?php endif;
do_action('woocommerce_email_footer', $email);
