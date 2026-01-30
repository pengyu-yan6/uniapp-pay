# 快速启动指南

## 一、后端配置（5分钟）

### 1. 配置数据库

编辑 `uniapp/backend/.env`：

```env
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ypay_uniapp
DB_USERNAME=root
DB_PASSWORD=你的数据库密码
```

### 2. 创建数据库

```sql
CREATE DATABASE ypay_uniapp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. 配置 iKunPay 接口地址

编辑 `uniapp/backend/.env`：

```env
IKUNPAY_API_BASE=https://pay.ikunpay.cn/
```

### 4. 测试后端

访问：`http://localhost/uniapp/backend/api.php?action=send_sms`

如果看到 JSON 响应，说明后端配置成功。

**注意**：首次访问会自动创建数据表。

## 二、前端配置（3分钟）

### 1. 修改 API 地址

在所有页面文件中（`uniapp/pages/*/*.vue`），找到：

```javascript
const API_BASE = 'http://localhost/uniapp/backend/api.php'
```

修改为你的实际后端地址。

### 2. 使用 HBuilderX 打开项目

1. 打开 HBuilderX
2. 文件 -> 打开目录 -> 选择 `uniapp` 文件夹
3. 运行 -> 运行到浏览器 / 运行到小程序模拟器

## 三、测试流程

### 1. 注册账号

1. 打开应用，进入登录页
2. 输入手机号（如：13800138000）
3. 点击"获取验证码"（测试环境会返回验证码）
4. 输入验证码和密码
5. 点击"注册"

### 2. 配置商户信息

1. 登录后进入"商户设置"
2. 填写：
   - 商户号（从 iKunPay 后台获取）
   - 平台公钥（从 iKunPay 后台获取）
   - 商户私钥（从 iKunPay 后台生成）
3. 勾选使用的通道（微信/支付宝）
4. 点击"保存配置"

### 3. 生成收款二维码

1. 进入"收银台"首页
2. 选择支付通道（支付宝/微信）
3. 输入金额（如：0.01）
4. 输入备注（如：测试收款）
5. 点击"生成二维码"
6. 使用支付宝/微信扫码测试支付

### 4. 查看账单

1. 进入"账单"页面
2. 可以看到刚才创建的订单
3. 可以筛选日期和支付方式

## 四、打包发布

### 微信小程序

1. HBuilderX：发行 -> 小程序-微信
2. 填写 AppID（需要先注册微信小程序）
3. 点击"发行"
4. 上传到微信公众平台

### 支付宝小程序

1. HBuilderX：发行 -> 小程序-支付宝
2. 填写 AppID（需要先注册支付宝小程序）
3. 点击"发行"
4. 上传到支付宝开放平台

### Android / iOS

1. HBuilderX：发行 -> 原生 App-云打包
2. 配置证书
3. 选择打包平台
4. 点击"打包"
5. 下载安装包

## 五、常见问题

### Q: 数据库连接失败？

A: 检查 `.env` 中的数据库配置，确保数据库已创建。

### Q: 短信验证码收不到？

A: 当前为测试实现，验证码会在响应中返回。查看浏览器控制台或网络请求响应。

### Q: 二维码生成失败？

A: 
1. 检查商户配置是否正确
2. 检查商户号、公钥、私钥是否填写正确
3. 检查 iKunPay 后台是否已开通对应通道

### Q: 支付后账单状态未更新？

A: 需要实现支付回调处理。当前仅保存订单创建记录，支付状态需要通过回调更新。

## 六、下一步

1. **对接真实短信服务**：修改 `uniapp/backend/api.php` 中的 `send_sms_code()` 函数
2. **实现支付回调**：创建回调处理接口，更新账单状态
3. **优化 UI**：根据实际需求调整页面样式
4. **添加更多功能**：如订单详情、退款等

## 七、技术支持

- 查看 `README_UNIAPP.md` 了解详细文档
- 查看 iKunPay 官方文档：https://pay.ikunpay.cn/doc/index.html
- 查看 uniapp 官方文档：https://uniapp.dcloud.net.cn/
