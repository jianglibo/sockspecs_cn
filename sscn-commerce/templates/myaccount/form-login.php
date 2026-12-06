<?php
/** Guest login layout. Native password/register form markup based on WooCommerce 9.9.0. */
use SockSpecsCN\Auth as A;
defined('ABSPATH') || exit;
remove_action('woocommerce_before_customer_login_form', 'SockSpecsCN\\Commerce\\login_button');
remove_action('woocommerce_before_customer_login_form', 'SockSpecsCN\\Privacy\\login_notice', 0);
do_action('woocommerce_before_customer_login_form');
$view = A\login_view(); $can_register = get_option('woocommerce_enable_myaccount_registration') === 'yes';
if (!$can_register && $view === 'register') $view = 'email';
?>
<section class="sscn-login-card" data-auth-view="<?php echo esc_attr($view); ?>">
<?php A\notice(); if ($view === 'pending'): ?>
<?php \SockSpecsCN\Registration\panel(); ?>
<p class="sscn-auth-switch"><?php A\login_view_link('email', '返回登录'); ?></p>
<?php else: ?>
<nav class="sscn-login-methods" aria-label="登录方式" <?php if ($view === 'register') echo 'hidden'; ?>>
<?php foreach (['phone'=>'手机验证码','email'=>'邮箱验证码','wechat'=>'微信登录','password'=>'账号密码'] as $key=>$label): ?>
<a href="<?php echo esc_url(A\login_view_url($key)); ?>" data-auth-show="<?php echo esc_attr($key); ?>" <?php if ($view === $key) echo 'aria-current="true"'; ?>><?php echo esc_html($label); ?></a>
<?php endforeach; ?>
</nav>
<div data-auth-panel="phone" <?php if ($view !== 'phone') echo 'hidden'; ?>><?php A\guest_panel(true); ?></div>
<div data-auth-panel="wechat" <?php if ($view !== 'wechat') echo 'hidden'; ?>><?php \SockSpecsCN\Commerce\login_button(); ?></div>
<div data-auth-panel="email" <?php if ($view !== 'email') echo 'hidden'; ?>>
<?php if (A\pending_phone() || !A\challenge_form(['email_login'])) A\request_form('email_login', '邮箱地址', '获取邮箱验证码'); ?>
</div>
<div data-auth-panel="password" <?php if ($view !== 'password') echo 'hidden'; ?>>
		<form class="woocommerce-form woocommerce-form-login login" method="post" action="<?php echo esc_url(A\login_view_url('password')); ?>" novalidate>

			<?php do_action( 'woocommerce_login_form_start' ); ?>

			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="username"><?php esc_html_e( 'Username or email address', 'woocommerce' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'woocommerce' ); ?></span></label>
				<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) && is_string( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" required aria-required="true" /><?php // @codingStandardsIgnoreLine ?>
			</p>
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="password"><?php esc_html_e( 'Password', 'woocommerce' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'woocommerce' ); ?></span></label>
				<input class="woocommerce-Input woocommerce-Input--text input-text" type="password" name="password" id="password" autocomplete="current-password" required aria-required="true" />
			</p>

			<?php do_action( 'woocommerce_login_form' ); ?>

			<p class="form-row">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox woocommerce-form-login__rememberme">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox" name="rememberme" type="checkbox" id="rememberme" value="forever" /> <span><?php esc_html_e( 'Remember me', 'woocommerce' ); ?></span>
				</label>
				<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
				<button type="submit" class="woocommerce-button button woocommerce-form-login__submit<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" name="login" value="<?php esc_attr_e( 'Log in', 'woocommerce' ); ?>"><?php esc_html_e( 'Log in', 'woocommerce' ); ?></button>
			</p>
			<p class="woocommerce-LostPassword lost_password">
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lost your password?', 'woocommerce' ); ?></a>
			</p>

			<?php do_action( 'woocommerce_login_form_end' ); ?>

		</form>
</div>
<?php if ($can_register): ?>
<div data-auth-panel="register" <?php if ($view !== 'register') echo 'hidden'; ?>>
		<form method="post" action="<?php echo esc_url(A\login_view_url('register')); ?>" class="woocommerce-form woocommerce-form-register register" <?php do_action( 'woocommerce_register_form_tag' ); ?> >

			<?php do_action( 'woocommerce_register_form_start' ); ?>

			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?>

				<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
					<label for="reg_username"><?php esc_html_e( 'Username', 'woocommerce' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'woocommerce' ); ?></span></label>
					<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="reg_username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" required aria-required="true" /><?php // @codingStandardsIgnoreLine ?>
				</p>

			<?php endif; ?>

			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="reg_email"><?php esc_html_e( 'Email address', 'woocommerce' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'woocommerce' ); ?></span></label>
				<input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo ( ! empty( $_POST['email'] ) ) ? esc_attr( wp_unslash( $_POST['email'] ) ) : ''; ?>" required aria-required="true" /><?php // @codingStandardsIgnoreLine ?>
			</p>

			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_password' ) ) : ?>

				<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
					<label for="reg_password"><?php esc_html_e( 'Password', 'woocommerce' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'woocommerce' ); ?></span></label>
					<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password" id="reg_password" autocomplete="new-password" required aria-required="true" />
				</p>

			<?php else : ?>

				<p><?php esc_html_e( 'A link to set a new password will be sent to your email address.', 'woocommerce' ); ?></p>

			<?php endif; ?>

			<?php do_action( 'woocommerce_register_form' ); ?>

			<p class="woocommerce-form-row form-row">
				<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
				<button type="submit" class="woocommerce-Button woocommerce-button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?> woocommerce-form-register__submit" name="register" value="<?php esc_attr_e( 'Register', 'woocommerce' ); ?>"><?php esc_html_e( 'Register', 'woocommerce' ); ?></button>
			</p>

			<?php do_action( 'woocommerce_register_form_end' ); ?>

		</form>
<p class="sscn-login-help">如果收件箱里没有，请检查垃圾邮件（Spam／Junk）文件夹。</p>
</div>
<p class="sscn-auth-switch" data-auth-register-link <?php if ($view === 'register') echo 'hidden'; ?>>没有账户？<?php A\login_view_link('register', '注册'); ?></p>
<p class="sscn-auth-switch" data-auth-login-link <?php if ($view !== 'register') echo 'hidden'; ?>>已有账户？<?php A\login_view_link('phone', '登录'); ?></p>
<?php endif; ?>
<p class="sscn-login-privacy" data-auth-privacy <?php if ($view === 'register') echo 'hidden'; ?>><?php if ($privacy = get_privacy_policy_url()): ?><a href="<?php echo esc_url($privacy); ?>">隐私政策</a><?php endif; ?></p>
<?php endif; ?>
</section>
<?php do_action('woocommerce_after_customer_login_form'); ?>
