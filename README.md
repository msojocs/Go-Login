# GoLogin
 适用于   Wordpress  的第三方登录插件

> [!WARNING]
> **旧版微信登录存在账号接管漏洞，可能影响 WordPress 管理员账号。**
>
> 旧版微信回调未可靠校验微信身份。仍部署旧版回调的站点，请立即停用旧版 GoLogin，升级到包含修复提交 `23dfd85` 的版本，并按[微信登录（GoAuth v2）](#微信登录goauth-v2)说明同步更新 GoAuth 服务和微信小程序，再启用微信登录。
>
> 升级不会撤销已签发的 WordPress 登录会话。曾部署旧版的站点应排查异常登录、管理员权限及第三方绑定变更，并撤销可疑账号的登录会话。


# TODO
1. 暂无？？

# 更新
1.0.4 修复fpm下回调没有生效
1.0.3 修复无微信时登陆表单标签没闭合
1.0.2 修复后台绑定链接小错误
1.0.1 更新class名称防止冲突
1.0.0 正式版 完善登录跳转机制
1.0.0 Alpha2 重写后台界面
1.0.0 Alpha1 改名了，修改大量内部代码

# 使用说明

1.上传插件到wordpress插件目录

2.启用

3.配置一下即可使用

# 回调地址
 | 类型   | 回调地址构成                  |
 |--------|-------------------------------|
 | qq     | domain/Gologin/callback/qq    |
 | 新浪   | domain/Gologin/callback/sina  |
 | 百度   | domain/Gologin/callback/baidu |
 | Github | domain/Gologin/callback/github|
| 微信   | 无入站回调，需要配置 GoAuth v2           |

## 微信登录（GoAuth v2）

1. 更新并部署 GoAuth 的 `phpApp`，同时更新微信小程序 `WxApp`。旧版 API 和小程序不再兼容。
2. 在 WordPress 的 `wp-config.php` 写入 `define('GOLOGIN_GOAUTH_URL', 'https://auth.example.com');`，换成你信任的 GoAuth v2 服务。WordPress 前台和后台须使用同源的 HTTPS 地址；反向代理须正确传递 HTTPS 状态。
3. 在 GoLogin 设置中启用微信登录。普通用户先用原有方式登录，再在自己的个人资料页扫码绑定。旧版绑定不会迁移，扫码不再自动创建账号；仅能使用旧版微信登录的用户需先通过站点原有的账号恢复流程找回账号。

WordPress 管理员和能管理用户权限的账号不能通过微信登录或绑定，请使用 WordPress 的原有认证方式。微信的浏览器会话需要 PHP Session；有多个 Web 节点时需共享 Session 存储。

# 缺陷

1. 有一些隐藏bug

# 预览
## 前台登录
![前台登录](/pic/preview/login.png)
![前台登录](/pic/preview/wp-login.png)

## 后台
![后台设置](/pic/preview/settings.png)

## 个人资料--头像
![头像](/pic/preview/avatars.png)

## 个人资料--绑定--未绑定
![绑定](/pic/preview/login-bind.png)
![未绑定](/pic/preview/login-unbind.png)


# 打赏支持~
### 如果你觉得不错，可以请作者喝杯奶茶，谢谢大家支持！

厚颜无耻 ╮(╯▽╰)╭

| 支付宝 | 微信 |
| ------- | ----- |
|![支付宝打赏](/pic/pay/AliPay.jpg)|![微信打赏](/pic/pay/WeChat.png)|

----
结束
