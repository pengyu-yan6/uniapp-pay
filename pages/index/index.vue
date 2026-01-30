<template>
  <view class="container">
    <!-- 主要内容区域 -->
    <view class="content-wrapper">
      <!-- 金额输入卡片 -->
      <view class="card amount-card">
        <view class="card-label">收款金额</view>
        <view class="amount-input-wrapper">
          <text class="currency-symbol">¥</text>
          <input class="amount-input" v-model="amount" type="digit" placeholder="0.00" />
        </view>
      </view>

      <!-- 备注和分类卡片 -->
      <view class="card info-card">
        <view class="info-item">
          <text class="info-label">收款备注</text>
          <input class="info-input" v-model="subject" placeholder="请输入备注信息" />
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">分类</text>
          <picker mode="selector" :range="categories" @change="onCategoryChange">
            <view class="info-picker">
              <text :class="['info-value', !currentCategory && 'placeholder']">
                {{ currentCategory || '请选择分类' }}
              </text>
              <text class="picker-arrow">›</text>
            </view>
          </picker>
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">二维码有效期</text>
          <text class="info-value">{{ expireLabel }}</text>
        </view>
      </view>

      <!-- 收款通道（分段选择，居中） -->
      <view class="channel-wrap">
        <view class="channel-segmented">
          <view
            v-for="(item, idx) in payTypes"
            :key="item.value"
            :class="['channel-option', currentPayTypeIndex === idx && 'channel-option-active']"
            @click="currentPayTypeIndex = idx"
          >
            <text class="channel-option-icon">{{ item.value === 'alipay' ? '💙' : '💚' }}</text>
            <text class="channel-option-text">{{ item.label }}</text>
          </view>
        </view>
      </view>

      <!-- 操作按钮 -->
      <view class="action-buttons">
        <button class="btn btn-generate" @click="createQr">
          <text class="btn-icon">📱</text>
          <text class="btn-text">生成二维码</text>
        </button>
        <button class="btn btn-save" :disabled="!qrUrl" @click="saveQr">
          <text class="btn-icon">💾</text>
          <text class="btn-text">保存二维码</text>
        </button>
      </view>

      <!-- 二维码显示区域 -->
      <view v-if="qrUrl" class="qr-container">
        <view class="qr-card">
          <image :src="qrUrl" mode="aspectFit" class="qr-image" />
          <text class="qr-tip">买家可用支付宝/微信扫码完成付款</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'

export default {
  data() {
    return {
      amount: '',
      subject: '',
      qrUrl: '',
      expireSeconds: 300,
      categories: ['商品', '餐饮', '服务'],
      currentCategory: '',
      payTypes: [
        { value: 'alipay', label: '支付宝收款' },
        { value: 'wxpay', label: '微信收款' }
      ],
      currentPayTypeIndex: 0
    }
  },
  computed: {
    currentPayType() {
      return this.payTypes[this.currentPayTypeIndex].value
    },
    currentPayTypeLabel() {
      return this.payTypes[this.currentPayTypeIndex].label
    },
    expireLabel() {
      return Math.floor(this.expireSeconds / 60) + ' 分钟'
    }
  },
  methods: {
    request,
    onPayTypeChange(e) {
      this.currentPayTypeIndex = Number(e.detail.value)
    },
    onCategoryChange(e) {
      this.currentCategory = this.categories[Number(e.detail.value)]
      if (this.currentCategory) {
        this.subject = this.currentCategory
      }
    },
    async createQr() {
      if (!this.amount) {
        uni.showToast({ title: '请输入金额', icon: 'none' })
        return
      }
      try {
        const data = await this.request('create_qr', {
          type: this.currentPayType,
          money: this.amount,
          subject: this.subject || '收款',
          expire_seconds: this.expireSeconds
        })
        this.qrUrl = data.qr_url || data.pay_url
      } catch (e) {}
    },
    async saveQr() {
      if (!this.qrUrl) return
      uni.downloadFile({
        url: this.qrUrl,
        success: (res) => {
          if (res.statusCode === 200) {
            uni.saveImageToPhotosAlbum({
              filePath: res.tempFilePath,
              success: () => {
                uni.showToast({ title: '保存成功', icon: 'success' })
              }
            })
          }
        }
      })
    },
  },
  onShow() {
    const token = uni.getStorageSync('token')
    if (!token) {
      uni.reLaunch({ url: '/pages/login/login' })
    }
  }
}
</script>

<style>
.container {
  min-height: 100vh;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  padding-bottom: 120rpx;
  position: relative;
}

.content-wrapper {
  padding: 40rpx 36rpx 16rpx;
  padding-top: 40rpx;
}

.card {
  background: #ffffff;
  border-radius: 24rpx;
  padding: 32rpx;
  margin-bottom: 32rpx;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.1);
}

.card:last-of-type {
  margin-bottom: 0;
}

.card-label {
  font-size: 26rpx;
  color: #909399;
  margin-bottom: 16rpx;
}

.channel-wrap {
  display: flex;
  justify-content: center;
  margin-top: 100rpx;
  margin-bottom: 48rpx;
}

.channel-segmented {
  display: flex;
  flex-direction: row;
  background: rgba(255, 255, 255, 0.95);
  border-radius: 48rpx;
  padding: 10rpx;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.1);
  width: 90%;
  max-width: 520rpx;
}

.channel-option {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10rpx;
  padding: 20rpx 24rpx;
  border-radius: 40rpx;
  transition: all 0.25s ease;
}

.channel-option-active {
  background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
  box-shadow: 0 4rpx 12rpx rgba(64, 158, 255, 0.35);
}

.channel-option-icon {
  font-size: 32rpx;
}

.channel-option-text {
  font-size: 28rpx;
  font-weight: 600;
  color: #606266;
}

.channel-option-active .channel-option-text {
  color: #ffffff;
}

.amount-card {
  padding: 44rpx 36rpx;
}

.amount-input-wrapper {
  display: flex;
  align-items: center;
  margin-top: 20rpx;
}

.currency-symbol {
  font-size: 48rpx;
  font-weight: 600;
  color: #303133;
  margin-right: 16rpx;
}

.amount-input {
  flex: 1;
  font-size: 56rpx;
  font-weight: 600;
  color: #303133;
}

.info-card {
  padding: 0;
}

.info-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 32rpx 36rpx;
}

.info-label {
  font-size: 28rpx;
  color: #606266;
}

.info-input {
  flex: 1;
  text-align: right;
  font-size: 28rpx;
  color: #303133;
}

.info-picker {
  display: flex;
  align-items: center;
  flex: 1;
  justify-content: flex-end;
}

.info-value {
  font-size: 28rpx;
  color: #303133;
}

.info-value.placeholder {
  color: #c0c4cc;
}

.picker-arrow {
  font-size: 32rpx;
  color: #c0c4cc;
  margin-left: 16rpx;
}

.info-divider {
  height: 1rpx;
  background: #ebeef5;
  margin: 0 36rpx;
}

.action-buttons {
  display: flex;
  gap: 32rpx;
  margin-top: 48rpx;
}

.btn {
  flex: 1;
  height: 100rpx;
  border-radius: 50rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
  border: none;
  font-size: 32rpx;
  font-weight: 600;
  box-shadow: 0 8rpx 20rpx rgba(0, 0, 0, 0.15);
}

.btn-generate {
  background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
  color: #ffffff;
}

.btn-save {
  background: linear-gradient(135deg, #67c23a 0%, #85ce61 100%);
  color: #ffffff;
}

.btn-save[disabled] {
  background: #e4e7ed;
  color: #c0c4cc;
  box-shadow: none;
}

.btn-icon {
  font-size: 36rpx;
}

.btn-text {
  font-size: 32rpx;
}

.qr-container {
  margin-top: 48rpx;
}

.qr-card {
  background: #ffffff;
  border-radius: 24rpx;
  padding: 40rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.1);
}

.qr-image {
  width: 500rpx;
  height: 500rpx;
  border-radius: 16rpx;
}

.qr-tip {
  margin-top: 24rpx;
  font-size: 26rpx;
  color: #909399;
  text-align: center;
}
</style>

