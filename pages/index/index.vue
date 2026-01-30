<template>
  <view class="container">
    <!-- 主要内容区域 -->
    <view class="content-wrapper">
      <!-- 二维码显示区域（顶部，始终显示、固定大小） -->
      <view class="qr-container qr-container-fixed">
        <view class="qr-card">
          <image v-if="qrDisplaySrc" :src="qrDisplaySrc" mode="aspectFit" class="qr-image" />
          <canvas
            v-else-if="payUrl"
            canvas-id="payQrCode"
            id="payQrCode"
            class="qr-canvas"
            :style="{ width: qrSizePx + 'px', height: qrSizePx + 'px' }"
          />
          <view v-else class="qr-placeholder">
            <text class="qr-placeholder-text">点击下方「生成二维码」</text>
          </view>
          <text class="qr-tip">{{ payUrl ? '买家可用支付宝/微信扫码完成付款' : '' }}</text>
        </view>
      </view>

      <!-- 金额 + 通道 + 按钮 紧凑区 -->
      <view class="card amount-card compact">
        <view class="amount-row">
          <text class="currency-symbol">¥</text>
          <input class="amount-input" v-model="amount" type="digit" placeholder="0.00" />
        </view>
      </view>

      <view class="channel-wrap compact">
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

      <view class="action-buttons compact">
        <button class="btn btn-generate" :disabled="generatingQr" @click="createQr">
          <text class="btn-icon">📱</text>
          <text class="btn-text">{{ generatingQr ? '生成中...' : '生成二维码' }}</text>
        </button>
        <button class="btn btn-save" :disabled="!payUrl" @click="saveQr">
          <text class="btn-icon">💾</text>
          <text class="btn-text">保存二维码</text>
        </button>
      </view>

      <!-- 备注 / 分类 / 有效期（可折叠或次要信息） -->
      <view class="card info-card compact">
        <view class="info-item">
          <text class="info-label">收款备注</text>
          <input class="info-input" v-model="subject" placeholder="选填" />
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">分类</text>
          <picker mode="selector" :range="categories" @change="onCategoryChange">
            <view class="info-picker">
              <text :class="['info-value', !currentCategory && 'placeholder']">{{ currentCategory || '请选择' }}</text>
              <text class="picker-arrow">›</text>
            </view>
          </picker>
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">有效期</text>
          <text class="info-value">{{ expireLabel }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'
import UQRCode from 'uqrcodejs'

export default {
  data() {
    return {
      amount: '',
      subject: '',
      payUrl: '',
      qrDisplaySrc: '',
      qrSizePx: 320,
      expireSeconds: 300,
      categories: ['商品', '餐饮', '服务'],
      currentCategory: '',
      payTypes: [
        { value: 'alipay', label: '支付宝收款' },
        { value: 'wxpay', label: '微信收款' }
      ],
      currentPayTypeIndex: 0,
      generatingQr: false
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
      if (this.generatingQr) return
      this.generatingQr = true
      try {
        const data = await this.request('create_qr', {
          type: this.currentPayType,
          money: this.amount,
          subject: this.subject || '收款',
          expire_seconds: this.expireSeconds
        })
        const url = data.qr_url || data.pay_url
        if (!url) {
          uni.showToast({ title: '未获取到二维码链接', icon: 'none' })
          return
        }
        this.payUrl = url
        if (data.qr_image) {
          this.qrDisplaySrc = data.qr_image
        } else {
          this.qrDisplaySrc = ''
          this.$nextTick(() => {
            this.drawQrCanvas()
          })
        }
      } catch (e) {
        // 错误已在 request 中提示
      } finally {
        this.generatingQr = false
      }
    },
    drawQrCanvas() {
      if (!this.payUrl) return
      const that = this
      const qr = new UQRCode()
      qr.data = this.payUrl
      qr.size = this.qrSizePx
      qr.make()
      const ctx = uni.createCanvasContext('payQrCode', this)
      qr.canvasContext = ctx
      qr.drawCanvas().then(() => {
        ctx.draw(false, () => {
          setTimeout(() => {
        uni.canvasToTempFilePath({
          canvasId: 'payQrCode',
          width: that.qrSizePx,
          height: that.qrSizePx,
              success(res) {
                that.qrDisplaySrc = res.tempFilePath
              },
              fail(err) {
                console.error('canvasToTempFilePath fail', err)
              }
            }, that)
          }, 350)
        })
      }).catch(() => {})
    },
    async saveQr() {
      if (!this.payUrl) return
      const that = this
      const src = this.qrDisplaySrc
      if (src) {
        if (src.startsWith('data:')) {
          try {
            const fs = uni.getFileSystemManager()
            const base64 = src.replace(/^data:image\/\w+;base64,/, '')
            let basePath = ''
            if (typeof wx !== 'undefined' && wx.env && wx.env.USER_DATA_PATH) {
              basePath = wx.env.USER_DATA_PATH
            } else if (typeof plus !== 'undefined' && plus.io) {
              basePath = plus.io.convertLocalFileSystemURL('_doc')
            }
            const path = basePath ? basePath + '/qr_' + Date.now() + '.png' : ''
            if (!path) {
              uni.showToast({ title: '当前环境不支持保存', icon: 'none' })
              return
            }
            fs.writeFileSync(path, base64, 'base64')
            uni.saveImageToPhotosAlbum({
              filePath: path,
              success: () => { uni.showToast({ title: '保存成功', icon: 'success' }) },
              fail: (err) => {
                if (err.errMsg && err.errMsg.indexOf('auth') !== -1) {
                  uni.showToast({ title: '请授权保存到相册', icon: 'none' })
                } else {
                  uni.showToast({ title: '保存失败', icon: 'none' })
                }
              }
            })
          } catch (e) {
            uni.showToast({ title: '保存失败', icon: 'none' })
          }
        } else {
          uni.saveImageToPhotosAlbum({
            filePath: src,
            success: () => { uni.showToast({ title: '保存成功', icon: 'success' }) },
            fail: (err) => {
              if (err.errMsg && err.errMsg.indexOf('auth') !== -1) {
                uni.showToast({ title: '请授权保存到相册', icon: 'none' })
              } else {
                uni.showToast({ title: '保存失败', icon: 'none' })
              }
            }
          })
        }
        return
      }
      setTimeout(() => {
        uni.canvasToTempFilePath({
          canvasId: 'payQrCode',
          width: that.qrSizePx,
          height: that.qrSizePx,
          success(res) {
            uni.saveImageToPhotosAlbum({
              filePath: res.tempFilePath,
              success: () => { uni.showToast({ title: '保存成功', icon: 'success' }) },
              fail: (err) => {
                if (err.errMsg && err.errMsg.indexOf('auth') !== -1) {
                  uni.showToast({ title: '请授权保存到相册', icon: 'none' })
                } else {
                  uni.showToast({ title: '保存失败', icon: 'none' })
                }
              }
            })
          },
          fail: () => { uni.showToast({ title: '导出二维码失败', icon: 'none' }) }
        }, that)
      }, 400)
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
  padding: 24rpx 28rpx 120rpx;
}

.card {
  background: #ffffff;
  border-radius: 20rpx;
  padding: 28rpx 24rpx;
  margin-bottom: 20rpx;
  box-shadow: 0 6rpx 20rpx rgba(0, 0, 0, 0.08);
}

.card.compact {
  padding: 20rpx 24rpx;
  margin-bottom: 16rpx;
}

.amount-card.compact {
  margin-top: 48rpx;
}

.channel-wrap {
  display: flex;
  justify-content: center;
  margin-bottom: 20rpx;
}

.channel-wrap.compact {
  margin-top: 0;
  margin-bottom: 16rpx;
}

.channel-segmented {
  display: flex;
  flex-direction: row;
  background: rgba(255, 255, 255, 0.95);
  border-radius: 40rpx;
  padding: 8rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.08);
  width: 100%;
}

.channel-option {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8rpx;
  padding: 16rpx 20rpx;
  border-radius: 32rpx;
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

.amount-card .amount-row {
  display: flex;
  align-items: center;
}

.currency-symbol {
  font-size: 40rpx;
  font-weight: 600;
  color: #303133;
  margin-right: 12rpx;
}

.amount-input {
  flex: 1;
  font-size: 44rpx;
  font-weight: 600;
  color: #303133;
}

.info-card.compact {
  padding: 0;
}

.info-card .info-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 22rpx 24rpx;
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

.info-card .info-divider {
  height: 1rpx;
  background: #ebeef5;
  margin: 0 24rpx;
}

.action-buttons {
  display: flex;
  gap: 24rpx;
  margin-top: 24rpx;
}

.action-buttons.compact {
  margin-top: 0;
  margin-bottom: 20rpx;
}

.btn {
  flex: 1;
  height: 88rpx;
  border-radius: 44rpx;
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

.btn-generate[disabled] {
  background: #a0cfff;
  color: #ffffff;
  opacity: 0.85;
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

/* 顶部固定大小二维码区，始终显示 */
.qr-container-fixed {
  margin-top: 0;
  margin-bottom: 30rpx;
  flex-shrink: 0;
}

.qr-card {
  background: #ffffff;
  border-radius: 20rpx;
  padding: 24rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  box-shadow: 0 6rpx 20rpx rgba(0, 0, 0, 0.08);
  min-height: 360rpx;
  box-sizing: border-box;
}

.qr-image,
.qr-canvas {
  width: 320rpx;
  height: 320rpx;
  border-radius: 12rpx;
  flex-shrink: 0;
}

.qr-placeholder {
  width: 320rpx;
  height: 320rpx;
  border-radius: 12rpx;
  background: #f5f7fa;
  display: flex;
  align-items: center;
  justify-content: center;
}

.qr-placeholder-text {
  font-size: 26rpx;
  color: #909399;
}

.qr-tip {
  margin-top: 16rpx;
  font-size: 24rpx;
  color: #909399;
  text-align: center;
  min-height: 36rpx;
}
</style>

