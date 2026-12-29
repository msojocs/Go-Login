<?php
function wx_login($token) {
    $ajax_url = admin_url('admin-ajax.php');
    ?>
    <!doctype html>
    <html lang="zh-CN">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>微信扫码登录</title>
    <body style="text-align:center;font-family:system-ui,sans-serif">
        <h1>微信扫码<?php echo is_user_logged_in() ? '绑定' : '登录'; ?></h1>
        <p id="goauth-status" role="status">正在获取二维码……</p>
        <img id="goauth-qr" width="300" height="300" alt="微信扫码二维码" hidden>
        <p><button type="button" id="goauth-refresh">重新获取</button></p>
        <form id="goauth-finish" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="Gologin_goauth_finish">
            <input type="hidden" name="flow" value="<?php echo esc_attr($token); ?>">
        </form>
        <script>
        (function () {
            const finish = document.getElementById('goauth-finish');
            const refresh = document.getElementById('goauth-refresh');
            const status = document.getElementById('goauth-status');
            const image = document.getElementById('goauth-qr');
            const ajaxUrl = <?php echo wp_json_encode($ajax_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            let generation = 0;
            let timer;

            async function request(action) {
                const body = new URLSearchParams({ action: action, flow: finish.elements.flow.value });
                const response = await fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body });
                if (!response.ok) {
                    throw new Error(response.status === 410 ? '二维码已过期，请重新获取。' : '扫码服务不可用，请重试。');
                }
                const result = await response.json();
                return result.data;
            }

            async function poll(current) {
                try {
                    const result = await request('Gologin_goauth_check');
                    if (current !== generation) {
                        return;
                    }
                    if (result.ready) {
                        refresh.disabled = true;
                        status.textContent = '授权已确认，正在处理……';
                        finish.submit();
                    } else {
                        timer = setTimeout(function () { poll(current); }, 2500);
                    }
                } catch (error) {
                    if (current === generation) {
                        status.textContent = error.message;
                        image.hidden = true;
                    }
                }
            }

            async function getQr() {
                const current = ++generation;
                clearTimeout(timer);
                refresh.disabled = true;
                image.hidden = true;
                status.textContent = '正在获取二维码……';
                try {
                    const result = await request('Gologin_goauth_qr_gen');
                    image.src = result.qrcode;
                    image.hidden = false;
                    status.textContent = '请使用微信扫描二维码，并确认站点后授权。';
                    timer = setTimeout(function () { poll(current); }, 2500);
                } catch (error) {
                    status.textContent = error.message;
                } finally {
                    refresh.disabled = false;
                }
            }

            refresh.addEventListener('click', getQr);
            getQr();
        })();
        </script>
    </body>
    </html>
    <?php
}
