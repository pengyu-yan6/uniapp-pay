<template>
  <view class="container">
    <!-- 商户信息卡片 -->
    <view class="card">
      <view class="card-header">
        <text class="card-title">配置信息</text>
      </view>
      <view class="card-body">
        <view class="form-item">
          <text class="form-label">商户号（PID）</text>
          <textarea
            class="form-textarea form-textarea-pid"
            v-model="merchantId"
            placeholder="请输入商户号"
            maxlength="64"
          />
        </view>
        <view class="form-item">
          <text class="form-label">平台公钥</text>
          <textarea
            class="form-textarea form-textarea-key"
            v-model="platformPublicKey"
            placeholder="从商户后台获取平台公钥，粘贴完整公钥内容"
            maxlength="3000"
          />
        </view>
        <view class="form-item">
          <text class="form-label">商户私钥</text>
          <textarea
            class="form-textarea form-textarea-key"
            v-model="merchantPrivateKey"
            placeholder="请妥善保管商户私钥，粘贴完整私钥内容"
            maxlength="3000"
          />
        </view>
      </view>
    </view>

    <!-- 收款通道卡片 -->
    <view class="card">
      <view class="card-header">
        <text class="card-title">收款通道</text>
      </view>
      <view class="card-body">
        <view class="channel-item" @click="useWechat = !useWechat">
          <view class="channel-info">
            <text class="channel-icon">💚</text>
            <text class="channel-name">微信收款</text>
          </view>
          <view class="switch-wrapper">
            <view :class="['switch', useWechat && 'switch-active']">
              <view :class="['switch-dot', useWechat && 'switch-dot-active']"></view>
            </view>
          </view>
        </view>
        <view class="divider"></view>
        <view class="channel-item" @click="useAlipay = !useAlipay">
          <view class="channel-info">
            <text class="channel-icon">💙</text>
            <text class="channel-name">支付宝收款</text>
          </view>
          <view class="switch-wrapper">
            <view :class="['switch', useAlipay && 'switch-active']">
              <view :class="['switch-dot', useAlipay && 'switch-dot-active']"></view>
            </view>
          </view>
        </view>
      </view>
    </view>

    <!-- 保存按钮 -->
    <button class="btn-save" @click="saveConfig">保存配置</button>
    
    <!-- 配置说明 -->
    <view class="tip-card">
      <view class="tip-header">
        <text class="tip-icon">ℹ️</text>
        <text class="tip-title">配置说明</text>
      </view>
      <view class="tip-content">
        <text class="tip-item">1. 商户号、平台公钥、商户私钥请在 iKunPay 商户后台获取</text>
        <text class="tip-item">2. 配置保存后将存储在服务器，换设备登录无需重新配置</text>
        <text class="tip-item">3. 请确保私钥安全，不要泄露给他人</text>
      </view>
    </view>

    <!-- 退出登录 -->
    <view class="logout-section">
      <button class="btn-logout" @click="logout">退出登录</button>
    </view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'

export default {
  data() {
    return {
      merchantId: '',
      platformPublicKey: '',
      merchantPrivateKey: '',
      useWechat: false,
      useAlipay: true
    }
  },
  methods: {
    logout() {
      uni.showModal({
        title: '提示',
        content: '确定要退出登录吗？',
        success: (res) => {
          if (res.confirm) {
            uni.removeStorageSync('token')
            uni.reLaunch({ url: '/pages/login/login' })
          }
        }
      })
    },
    async loadConfig() {
      try {
        const data = await request('get_merchant_config', {}, 'GET')
        if (data) {
          this.merchantId = data.merchant_id || ''
          this.platformPublicKey = data.platform_public_key || ''
          this.merchantPrivateKey = data.merchant_private_key || ''
          this.useWechat = !!Number(data.use_wechat)
          this.useAlipay = !!Number(data.use_alipay)
        }
      } catch (e) {}
    },
    async saveConfig() {
      if (!this.merchantId || !this.platformPublicKey || !this.merchantPrivateKey) {
        uni.showToast({ title: '请完整填写商户信息', icon: 'none' })
        return
      }
      if (!this.useWechat && !this.useAlipay) {
        uni.showToast({ title: '请至少选择一个收款通道', icon: 'none' })
        return
      }
      try {
        await request('save_merchant_config', {
          merchant_id: this.merchantId,
          platform_public_key: this.platformPublicKey,
          merchant_private_key: this.merchantPrivateKey,
          use_wechat: this.useWechat ? 1 : 0,
          use_alipay: this.useAlipay ? 1 : 0,
          extra: null
        })
        uni.showToast({ title: '保存成功', icon: 'success' })
      } catch (e) {}
    }
  },
  onShow() {
    this.loadConfig()
  }
}
</script>

<style>
.container {
  min-height: 100vh;
  background: #f5f7fa;
  padding: 30rpx;
  padding-bottom: 120rpx;
}

.card {
  background: #ffffff;
  border-radius: 24rpx;
  margin-bottom: 24rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.08);
  overflow: hidden;
}

.card-header {
  padding: 32rpx;
  border-bottom: 1rpx solid #ebeef5;
}

.card-title {
  font-size: 32rpx;
  font-weight: 600;
  color: #303133;
}

.card-body {
  padding: 32rpx;
}

.form-item {
  margin-bottom: 32rpx;
}

.form-item:last-child {
  margin-bottom: 0;
}

.form-label {
  display: block;
  font-size: 28rpx;
  color: #606266;
  margin-bottom: 16rpx;
  font-weight: 500;
}

.form-textarea-pid {
  /* 商户号通常较短：做成更紧凑的“单行输入”观感 */
  min-height: 76rpx;
  height: 76rpx;
  line-height: 40rpx;
  width: 80%;
  max-width: 560rpx;
  margin: 0 auto;
  padding: 18rpx 20rpx;
  border-radius: 18rpx;
  font-size: 28rpx;
}

.form-input {
  width: 100%;
  padding: 24rpx;
  background: #f5f7fa;
  border-radius: 12rpx;
  font-size: 28rpx;
  color: #303133;
  border: 1rpx solid #e4e7ed;
  box-sizing: border-box;
  display: block;
}

.form-input:focus {
  border-color: #409eff;
  background: #ffffff;
}

.form-textarea {
  width: 100%;
  min-height: 200rpx;
  padding: 24rpx;
  background: #f5f7fa;
  border-radius: 12rpx;
  font-size: 24rpx;
  color: #303133;
  border: 1rpx solid #e4e7ed;
  box-sizing: border-box;
  line-height: 1.5;
  overflow: hidden;
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
}

.form-textarea-key {
  min-height: 360rpx;
  font-family: monospace;
  word-break: break-all;
  word-wrap: break-word;
  overflow-wrap: break-word;
  max-width: 100%;
  white-space: pre-wrap;
}

/* 覆盖 .form-textarea 的默认高度，让 PID 更像单行输入 */
.form-textarea.form-textarea-pid {
  min-height: 56rpx;
  height: 56rpx;
  line-height: 28rpx;
  padding: 14rpx 18rpx;
  width: 70%;
  max-width: 480rpx;
  margin: 0 auto;
  border-radius: 16rpx;
  font-size: 28rpx;
}

.form-textarea:focus {
  border-color: #409eff;
  background: #ffffff;
}

.channel-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 24rpx 0;
}

.channel-info {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.channel-icon {
  font-size: 40rpx;
}

.channel-name {
  font-size: 30rpx;
  color: #303133;
  font-weight: 500;
}

.divider {
  height: 1rpx;
  background: #ebeef5;
  margin: 8rpx 0;
}

.switch-wrapper {
  display: flex;
  align-items: center;
}

.switch {
  width: 88rpx;
  height: 48rpx;
  background: #dcdfe6;
  border-radius: 24rpx;
  position: relative;
  transition: all 0.3s;
}

.switch-active {
  background: #409eff;
}

.switch-dot {
  width: 40rpx;
  height: 40rpx;
  background: #ffffff;
  border-radius: 50%;
  position: absolute;
  top: 4rpx;
  left: 4rpx;
  transition: all 0.3s;
  box-shadow: 0 2rpx 8rpx rgba(0, 0, 0, 0.15);
}

.switch-dot-active {
  left: 44rpx;
}

.btn-save {
  width: 100%;
  height: 96rpx;
  background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
  color: #ffffff;
  border-radius: 48rpx;
  font-size: 32rpx;
  font-weight: 600;
  border: none;
  margin-top: 24rpx;
  box-shadow: 0 8rpx 20rpx rgba(64, 158, 255, 0.3);
}

.tip-card {
  background: #ffffff;
  border-radius: 24rpx;
  padding: 32rpx;
  margin-top: 24rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.08);
}

.tip-header {
  display: flex;
  align-items: center;
  gap: 12rpx;
  margin-bottom: 20rpx;
}

.tip-icon {
  font-size: 32rpx;
}

.tip-title {
  font-size: 30rpx;
  font-weight: 600;
  color: #303133;
}

.tip-content {
  display: flex;
  flex-direction: column;
  gap: 12rpx;
}

.tip-item {
  font-size: 26rpx;
  color: #606266;
  line-height: 1.8;
}

.logout-section {
  margin-top: 40rpx;
}

.btn-logout {
  width: 100%;
  height: 96rpx;
  background: linear-gradient(135deg, #f56c6c 0%, #ff7875 100%);
  color: #ffffff;
  border-radius: 48rpx;
  font-size: 32rpx;
  font-weight: 600;
  border: none;
  box-shadow: 0 8rpx 20rpx rgba(245, 108, 108, 0.3);
}

</style>
