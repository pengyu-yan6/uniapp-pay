# YPay 跨平台收银台 uniapp 项目

基于 uniapp 开发的跨平台收银台应用，支持一键打包到微信小程序、支付宝小程序、Android、iOS 四大平台。

## 项目结构

```
Ypay-2025-9-18/
├── uniapp/              # uniapp 前端项目
│   ├── backend/         # 后端 API（独立于现有支付系统）
│   │   ├── api.php      # 统一 API 接口
│   │   └── .env         # 环境配置文件
│   ├── pages/           # 页面目录
│   │   ├── login/       # 登录注册页
│   │   ├── index/       # 收银台首页（二维码生成）
│   │   ├── bills/       # 账单查询页
│   │   ├── settings/    # 商户设置页
│   │   └── payout/      # 代付页面
│   ├── App.vue          # 应用入口
│   ├── main.js          # 主入口文件
│   ├── manifest.json    # 应用配置
│   └── pages.json       # 页面路由配置
└── SDK/                 # 支付 SDK（使用 V2 接口）
```

## 功能特性

### 1. 用户系统
- ✅ 手机号注册（短信验证码）
- ✅ 密码登录
- ✅ Token 认证

### 2. 商户配置
- ✅ 商户号（PID）配置
- ✅ 平台公钥配置
- ✅ 商户私钥配置
- ✅ 收款通道选择（微信/支付宝）
- ✅ 配置云端存储，换设备无需重新配置

### 3. 收款功能
- ✅ 选择支付通道（支付宝/微信）
- ✅ 输入收款金额
- ✅ 设置收款分类/备注
- ✅ 生成收款二维码
- ✅ 保存二维码到相册
- ✅ 二维码有效期设置

### 4. 账单管理
- ✅ 查看所有账单记录
- ✅ 按日期范围筛选
- ✅ 按支付方式筛选（微信/支付宝）
- ✅ 显示订单状态（已支付/未支付）

### 5. 代付功能
- ✅ 代付金额输入
- ✅ 收款人信息填写（姓名、账号、开户行）
- ✅ 提交代付申请

## 快速开始

### 1. 数据库配置

编辑 `uniapp/backend/.env` 文件，配置数据库连接信息：

```env
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ypay_uniapp
DB_USERNAME=root
DB_PASSWORD=your_password
```

首次访问 `uniapp/backend/api.php` 时会自动创建所需的数据表。

### 2. 短信配置（可选）

如需真实短信验证码功能，请在 `uniapp/backend/.env` 中配置：

```env
SMS_PROVIDER=aliyun        # 或 tencent
SMS_ACCESS_KEY_ID=your_access_key_id
SMS_ACCESS_KEY_SECRET=your_access_key_secret
SMS_SIGN_NAME=您的签名
SMS_TEMPLATE_CODE_LOGIN=SMS_0000001
```

**注意**：当前 `api.php` 中的短信发送为伪实现，测试环境会返回验证码，生产环境需要对接真实短信服务。

### 3. iKunPay 平台配置

编辑 `uniapp/backend/.env`：

```env
IKUNPAY_API_BASE=https://pay.ikunpay.cn/
```

### 4. uniapp 配置

#### 修改 API 地址

在所有页面文件中（`pages/*/*.vue`），找到 `API_BASE` 常量并修改为你的后端地址：

```javascript
const API_BASE = 'http://your-domain.com/uniapp/backend/api.php'
```

#### 开发环境配置

1. 使用 HBuilderX 打开 `uniapp` 目录
2. 在 `manifest.json` 中配置小程序 AppID（如需要）
3. 运行到微信开发者工具 / 支付宝开发者工具 / 手机等

### 5. 打包发布

#### 微信小程序
1. HBuilderX：发行 -> 小程序-微信
2. 填写小程序 AppID
3. 打包后上传到微信公众平台

#### 支付宝小程序
1. HBuilderX：发行 -> 小程序-支付宝
2. 填写小程序 AppID
3. 打包后上传到支付宝开放平台

#### Android / iOS
1. HBuilderX：发行 -> 原生 App-云打包
2. 配置证书和签名
3. 打包下载安装包

## 使用流程

### 商户端操作流程

1. **注册/登录**
   - 打开应用，输入手机号
   - 获取短信验证码（测试环境会直接返回验证码）
   - 设置密码并完成注册
   - 或使用手机号+密码登录

2. **配置商户信息**
   - 进入"商户设置"页面
   - 填写商户号（从 iKunPay 后台获取）
   - 填写平台公钥（从 iKunPay 后台获取）
   - 填写商户私钥（从 iKunPay 后台生成并保存）
   - 勾选使用的收款通道（微信/支付宝）
   - 点击"保存配置"

3. **生成收款二维码**
   - 进入"收银台"首页
   - 选择支付通道（支付宝/微信）
   - 输入收款金额
   - 选择或输入收款分类
   - 点击"生成二维码"
   - 买家扫码完成支付

4. **查看账单**
   - 进入"账单"页面
   - 可筛选日期范围和支付方式
   - 查看订单状态和支付时间

5. **代付功能**
   - 进入"代付"页面
   - 填写代付金额、收款人信息
   - 提交代付申请

### 买家端操作流程

1. 扫描商户生成的收款二维码
2. 跳转到支付宝/微信支付页面
3. 确认订单信息并完成支付
4. 支付完成后自动返回

## API 接口说明

### 后端接口地址

所有接口统一通过 `uniapp/backend/api.php` 提供，通过 `action` 参数区分不同功能。

### 接口列表

| action | 方法 | 说明 | 需要登录 |
|--------|------|------|---------|
| send_sms | POST | 发送短信验证码 | 否 |
| register | POST | 用户注册 | 否 |
| login | POST | 用户登录 | 否 |
| get_merchant_config | GET | 获取商户配置 | 是 |
| save_merchant_config | POST | 保存商户配置 | 是 |
| create_qr | POST | 生成收款二维码 | 是 |
| list_bills | GET | 查询账单列表 | 是 |
| payout | POST | 提交代付 | 是 |

### 认证方式

需要登录的接口，在请求头中添加：

```
Authorization: Bearer {token}
```

登录/注册成功后会返回 `token`，请使用 `uni.setStorageSync('token', token)` 保存。

## 数据库表结构

### users（用户表）
- id: 用户ID
- mobile: 手机号（唯一）
- password: 密码（BCRYPT 加密）
- created_at: 创建时间

### sms_codes（短信验证码表）
- id: 记录ID
- mobile: 手机号
- code: 验证码
- scene: 场景（register/login等）
- expired_at: 过期时间
- created_at: 创建时间

### merchant_configs（商户配置表）
- id: 配置ID
- user_id: 用户ID（外键）
- merchant_id: 商户号
- platform_public_key: 平台公钥
- merchant_private_key: 商户私钥
- use_wechat: 是否使用微信（0/1）
- use_alipay: 是否使用支付宝（0/1）
- extra: 扩展字段（JSON）
- created_at: 创建时间
- updated_at: 更新时间

### bills（账单表）
- id: 账单ID
- user_id: 用户ID（外键）
- trade_no: 平台订单号
- out_trade_no: 商户订单号
- type: 支付方式（alipay/wxpay）
- amount: 金额
- status: 状态（0未支付/1已支付）
- subject: 订单标题
- paid_at: 支付时间
- created_at: 创建时间

### payouts（代付记录表）
- id: 记录ID
- user_id: 用户ID（外键）
- transfer_no: 代付单号
- amount: 代付金额
- account_name: 收款人姓名
- account_no: 收款账号
- bank_name: 开户行
- status: 状态（0待处理/1成功/2失败）
- created_at: 创建时间

## 注意事项

1. **安全性**
   - 生产环境请修改 Token 生成方式（当前为简单 base64，不推荐）
   - 商户私钥请妥善保管，不要泄露
   - 建议使用 HTTPS 部署后端 API

2. **短信服务**
   - 当前短信发送为伪实现，测试环境会返回验证码
   - 生产环境需要对接阿里云或腾讯云短信服务
   - 在 `api.php` 的 `send_sms_code()` 函数中实现真实发送逻辑

3. **支付回调**
   - 需要配置支付回调地址（notify_url）
   - 建议实现回调处理逻辑，更新账单状态

4. **跨域问题**
   - 后端已设置 CORS 头，允许跨域访问
   - 小程序环境不受跨域限制

5. **API 地址配置**
   - 开发环境：修改各页面中的 `API_BASE` 常量
   - 生产环境：建议使用环境变量或配置文件统一管理

## 技术栈

- **前端**：uniapp + Vue.js
- **后端**：PHP + PDO + MySQL
- **支付 SDK**：iKunPay V2 接口（RSA 签名）

## 开发说明

### 不修改现有支付系统

本项目完全独立于现有支付系统，所有代码位于：
- `backend/` 目录：独立后端 API
- `uniapp/` 目录：uniapp 前端项目

不会修改项目根目录下的任何现有文件。

### V2 接口使用

使用 `SDK/lib/EpayCore.class.php` 中的 V2 接口：
- 签名算法：RSA（SHA256WithRSA）
- 接口地址：`api/pay/create`（统一下单）
- 接口地址：`api/transfer/submit`（代付）

## 常见问题

### Q: 如何修改 API 地址？
A: 在所有页面文件的 `<script>` 部分，找到 `const API_BASE = '...'` 并修改为你的后端地址。

### Q: 短信验证码收不到？
A: 当前为测试实现，验证码会在响应中返回。生产环境需要对接真实短信服务。

### Q: 二维码生成失败？
A: 检查商户配置是否正确，确保商户号、公钥、私钥都已正确填写。

### Q: 如何打包到不同平台？
A: 使用 HBuilderX 的"发行"功能，选择对应平台进行打包。

## 许可证

本项目仅供学习和参考使用。
