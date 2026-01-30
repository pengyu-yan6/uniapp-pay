<template>
  <view class="container">
    <!-- 主要内容区域 -->
    <view class="content-wrapper">
      <!-- 二维码显示区域（顶部，始终显示、固定大小） -->
      <view class="qr-container qr-container-fixed">
        <view class="qr-card" :class="{ 'qr-card-expired': qrExpired, 'qr-card-paid': qrPaid }">
          <image v-if="qrDisplaySrc && !qrExpired" :src="qrDisplaySrc" mode="aspectFit" class="qr-image" />
          <image v-else-if="qrDisplaySrc && qrExpired" :src="qrDisplaySrc" mode="aspectFit" class="qr-image qr-image-expired" />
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
          <!-- 支付成功状态：绿色勾 + 买家已支付 -->
          <view v-if="qrPaid" class="qr-paid-overlay">
            <view class="qr-paid-icon">✓</view>
            <text class="qr-paid-text">买家已支付</text>
          </view>
          <text class="qr-tip">{{ qrPaid ? '本单已收款' : (qrExpired ? '二维码已过期，请重新生成' : (payUrl ? '买家可用支付宝/微信扫码完成付款' : '')) }}</text>
        </view>
      </view>

      <!-- 金额输入：与按钮同宽、居中 -->
      <view class="amount-wrap">
        <view class="card amount-card compact">
          <view class="amount-row">
            <text class="currency-symbol">¥</text>
            <input class="amount-input" v-model="amount" type="digit" placeholder="0.00" />
          </view>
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
            <image
              class="channel-option-icon"
              :src="item.value === 'alipay' ? '/static/alipay.svg' : '/static/wxpay.svg'"
              mode="aspectFit"
            />
            <text class="channel-option-text">{{ item.label }}</text>
          </view>
        </view>
      </view>

      <view class="action-buttons compact">
        <button class="btn btn-generate" :disabled="generatingQr" @click="createQr">
          <text class="btn-icon"></text>
          <text class="btn-text">{{ generatingQr ? '生成中...' : '生成二维码' }}</text>
        </button>
        <button class="btn btn-save" :disabled="!payUrl || qrExpired" @click="saveQr">
          <text class="btn-icon"></text>
          <text class="btn-text">保存二维码</text>
        </button>
      </view>

      <!-- 收款码牌海报预览 -->
      <view v-if="posterPreviewVisible" class="poster-mask">
        <view class="poster-dialog">
          <image v-if="posterImage" :src="posterImage" mode="widthFix" class="poster-image" />
          <view class="poster-actions">
            <button class="btn poster-btn-cancel" @click="posterPreviewVisible = false">取消</button>
            <button class="btn poster-btn-save" @click="confirmSavePoster">保存到相册</button>
          </view>
          <text class="poster-tip">如当前环境不支持自动保存，可长按图片手动保存。</text>
        </view>
      </view>

      <!-- 隐藏的海报 canvas（用于绘制电商码风格收款码牌） -->
      <canvas
        canvas-id="posterCanvas"
        id="posterCanvas"
        style="position:absolute;left:-9999px;top:-9999px;width:600px;height:900px"
      />

      <!-- 备注（内置选项 + 自定义）/ 有效期（可自定） -->
      <view class="card info-card compact">
        <view class="info-item">
          <text class="info-label">收款备注： </text>
          <picker v-if="!subjectIsCustom" mode="selector" :range="subjectOptions" @change="onSubjectPresetChange">
            <view class="info-picker">
              <text :class="['info-value', !subjectDisplay && 'placeholder']">{{ subjectDisplay || '请选择' }}</text>
              <text class="picker-arrow">›</text>
            </view>
          </picker>
          <view v-else class="info-input-row">
            <input class="info-input" v-model="subjectCustom" placeholder="输入自定义备注" />
            <text class="info-link" @click="subjectIsCustom = false">选预设</text>
          </view>
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">收款码样式</text>
          <picker
            v-if="posterTemplates.length"
            mode="selector"
            :range="posterTemplates"
            range-key="name"
            :value="posterTemplateIndex"
            @change="onPosterTemplateChange"
          >
            <view class="info-picker">
              <text class="info-value">{{ (posterTemplates[posterTemplateIndex] && posterTemplates[posterTemplateIndex].name) || '请选择' }}</text>
              <text class="picker-arrow">›</text>
            </view>
          </picker>
          <view v-else class="info-picker">
            <text class="info-value placeholder">加载中...</text>
          </view>
        </view>
        <view class="info-divider"></view>
        <view class="info-item">
          <text class="info-label">二维码有效期</text>
          <picker v-if="!expireIsCustom" mode="selector" :range="expireOptionsLabel" @change="onExpirePresetChange">
            <view class="info-picker">
              <text class="info-value">{{ expireDisplay }}</text>
              <text class="picker-arrow">›</text>
            </view>
          </picker>
          <view v-else class="info-input-row">
            <input class="info-input number" type="number" v-model.number="expireCustomMinutes" placeholder="分钟" @blur="applyExpireCustom" />
            <text class="info-unit">分钟</text>
            <text class="info-link" @click="expireIsCustom = false">选预设</text>
          </view>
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
      payUrl: '',
      qrDisplaySrc: '',
      qrExpireAt: 0,
      qrSizePx: 390,
      posterImage: '',
      posterPreviewVisible: false,
      savingPoster: false,
      subjectOptions: ['商品购买', '技术服务费','餐饮', '商城线下收银','自定义'],
      subjectPresetIndex: 0,
      subjectIsCustom: false,
      subjectCustom: '',
      expirePresetSeconds: [60, 180, 300, 600, 900, 1800],
      expirePresetIndex: 2,
      expireIsCustom: false,
      expireCustomMinutes: 5,
      payTypes: [
        { value: 'alipay', label: '支付宝收款' },
        { value: 'wxpay', label: '微信收款' }
      ],
      currentPayTypeIndex: 0,
      generatingQr: false,
      posterTemplates: [],
      posterTemplateIndex: 0,
      currentTradeNo: '',       // 当前二维码对应订单号，用于到期后关闭订单
      closeOrderTimer: null,    // 到期自动关闭订单的定时器
      qrPaid: false,            // 当前二维码是否已支付（用于显示买家已支付状态）
      pollOrderTimer: null      // 轮询订单状态的定时器
    }
  },
  computed: {
    currentPayType() {
      return this.payTypes[this.currentPayTypeIndex].value
    },
    currentPayTypeLabel() {
      return this.payTypes[this.currentPayTypeIndex].label
    },
    subjectDisplay() {
      if (this.subjectIsCustom) return this.subjectCustom || '自定义'
      return this.subjectOptions[this.subjectPresetIndex]
    },
    subject() {
      if (this.subjectIsCustom) return (this.subjectCustom || '').trim() || '收款'
      const v = this.subjectOptions[this.subjectPresetIndex]
      return v === '自定义' ? (this.subjectCustom || '').trim() || '收款' : v
    },
    expireOptionsLabel() {
      const arr = this.expirePresetSeconds.map(s => (s / 60) + '分钟')
      arr.push('自定义')
      return arr
    },
    expireDisplay() {
      if (this.expireIsCustom) return this.expireCustomMinutes + '分钟'
      return (this.expirePresetSeconds[this.expirePresetIndex] / 60) + '分钟'
    },
    expireSeconds() {
      if (this.expireIsCustom) return Math.max(60, Math.min(43200, (this.expireCustomMinutes || 5) * 60))
      return this.expirePresetSeconds[this.expirePresetIndex]
    },
    qrExpired() {
      return this.qrExpireAt > 0 && Date.now() > this.qrExpireAt
    }
  },
  methods: {
    request,
    onPayTypeChange(e) {
      this.currentPayTypeIndex = Number(e.detail.value)
    },
    onSubjectPresetChange(e) {
      const idx = Number(e.detail.value)
      this.subjectPresetIndex = idx
      if (this.subjectOptions[idx] === '自定义') {
        this.subjectIsCustom = true
      } else {
        this.subjectIsCustom = false
      }
    },
    onExpirePresetChange(e) {
      const idx = Number(e.detail.value)
      if (idx === this.expirePresetSeconds.length) {
        this.expireIsCustom = true
      } else {
        this.expirePresetIndex = idx
        this.expireIsCustom = false
      }
    },
    applyExpireCustom() {
      let m = this.expireCustomMinutes
      if (m < 1) m = 1
      if (m > 720) m = 720
      this.expireCustomMinutes = m
    },
    stopPollOrder() {
      if (this.pollOrderTimer) {
        clearInterval(this.pollOrderTimer)
        this.pollOrderTimer = null
      }
    },
    startPollOrder() {
      this.stopPollOrder()
      if (!this.currentTradeNo || this.qrExpired) return
      const poll = async () => {
        if (this.qrPaid || this.qrExpired) {
          this.stopPollOrder()
          return
        }
        try {
          const res = await this.request('query_order', { trade_no: this.currentTradeNo })
          const bill = res && res.bill
          if (bill && (bill.status === 1 || (res.platform && res.platform.status === 1))) {
            this.qrPaid = true
            this.stopPollOrder()
            uni.showToast({ title: '买家已支付', icon: 'success' })
          }
        } catch (e) {
          // 忽略单次查询失败，继续轮询
        }
      }
      poll()
      this.pollOrderTimer = setInterval(poll, 2500)
    },
    onPosterTemplateChange(e) {
      this.posterTemplateIndex = Number(e.detail.value)
    },
    async loadPosterTemplates() {
      try {
        const res = await this.request('list_poster_templates', {})
        const list = (res && res.list) ? res.list : []
        this.posterTemplates = list
        if (list.length && this.posterTemplateIndex >= list.length) {
          this.posterTemplateIndex = 0
        }
      } catch (e) {
        this.posterTemplates = []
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
        this.qrPaid = false
        this.qrExpireAt = (data.expire_time || 0) * 1000
        this.stopPollOrder()
        if (data.qr_image) {
          this.qrDisplaySrc = data.qr_image
        } else {
          this.qrDisplaySrc = ''
          this.$nextTick(() => {
            this.drawQrCanvas()
          })
        }
        // 到期后在支付网关关闭订单，使扫码无法再付款（网关可能不自动过期，需主动关单）
        if (this.closeOrderTimer) clearTimeout(this.closeOrderTimer)
        this.currentTradeNo = data.trade_no || ''
        if (this.currentTradeNo) {
          const ms = this.expireSeconds * 1000
          this.closeOrderTimer = setTimeout(() => {
            this.stopPollOrder()
            this.request('close_order', { trade_no: this.currentTradeNo }).catch(() => {})
            this.closeOrderTimer = null
          }, ms)
          this.startPollOrder()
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
      if (!this.qrDisplaySrc) {
        uni.showToast({ title: '请先生成二维码', icon: 'none' })
        return
      }
      try {
        uni.showLoading({ title: '生成中...' })
        // 调用后端生成带模板的收款码牌海报
        const templateId = (this.posterTemplates[this.posterTemplateIndex] && this.posterTemplates[this.posterTemplateIndex].id) || 'dianshangma'
        const res = await this.request('create_poster', {
          qr_url: this.payUrl,
          template: templateId,
          merchant_name: '' // 预留：后面可传入商户名
        })
        if (!res || !res.poster_url) {
          uni.showToast({ title: '生成海报失败', icon: 'none' })
          return
        }
        // 下载到本地，再预览 & 可保存
        uni.downloadFile({
          url: res.poster_url,
          success: (dRes) => {
            if (dRes.statusCode === 200) {
              this.posterImage = dRes.tempFilePath
              this.posterPreviewVisible = true
            } else {
              uni.showToast({ title: '下载海报失败', icon: 'none' })
            }
          },
          fail: () => {
            uni.showToast({ title: '下载海报失败', icon: 'none' })
          },
          complete: () => {
            uni.hideLoading()
          }
        })
      } catch (e) {
        uni.hideLoading()
      }
    },
    confirmSavePoster() {
      if (!this.posterImage) return
      if (this.savingPoster) return
      this.savingPoster = true
      uni.saveImageToPhotosAlbum({
        filePath: this.posterImage,
        success: () => {
          uni.showToast({ title: '保存成功', icon: 'success' })
          this.posterPreviewVisible = false
        },
        fail: (err) => {
          const msg = err.errMsg || ''
          if (msg.indexOf('auth') !== -1) {
            uni.showToast({ title: '请授权保存到相册', icon: 'none' })
          } else if (msg.indexOf('not yet implemented') !== -1 || msg.indexOf('not support') !== -1) {
            uni.showToast({ title: '当前运行环境不支持，请在真机或小程序中长按图片保存', icon: 'none', duration: 4000 })
          } else {
            uni.showToast({ title: '保存失败', icon: 'none' })
          }
        },
        complete: () => {
          this.savingPoster = false
        }
      })
    },
  },
  onShow() {
    const token = uni.getStorageSync('token')
    if (!token) {
      uni.reLaunch({ url: '/pages/login/login' })
      return
    }
    this.loadPosterTemplates()
  },
  onUnload() {
    this.stopPollOrder()
    if (this.closeOrderTimer) {
      clearTimeout(this.closeOrderTimer)
      this.closeOrderTimer = null
    }
  }
}
</script>

<style>
.container {
  min-height: 100vh;
  /* 与金色二维码面板协调的香槟金背景 */
  background: radial-gradient(circle at 20% 10%, rgba(255, 246, 204, 0.95) 0%, rgba(255, 216, 106, 0.65) 38%, rgba(243, 180, 22, 0.35) 70%, rgba(120, 75, 0, 0.18) 100%),
    linear-gradient(180deg, #fff9e6 0%, #f7d98a 45%, #d6a232 100%);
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

.amount-wrap {
  display: flex;
  justify-content: center;
  margin-top: 32rpx;
  margin-bottom: 0;
}

.amount-wrap {
  display: flex;
  justify-content: center;
}

.amount-wrap .card.amount-card.compact {
  width: 80%;
  max-width: 600rpx;
  margin-top: 0;
  flex-shrink: 0;
  border: 3rpx solid #FFD700;
  border-radius: 40rpx;
  background: linear-gradient(145deg, #ffffff 0%, #f8f9fa 100%);
  box-shadow: 
    0 8rpx 16rpx rgba(0, 0, 0, 0.1),
    0 4rpx 8rpx rgba(255, 215, 0, 0.2),
    inset 0 2rpx 4rpx rgba(255, 255, 255, 0.9),
    inset 0 -2rpx 4rpx rgba(0, 0, 0, 0.05);
  position: relative;
}

.amount-wrap .card.amount-card.compact::before {
  content: '';
  position: absolute;
  top: -3rpx;
  left: -3rpx;
  right: -3rpx;
  bottom: -3rpx;
  border-radius: 40rpx;
  background: linear-gradient(135deg, #FFD700 0%, #FFA500 50%, #FFD700 100%);
  z-index: -1;
  opacity: 0.3;
  filter: blur(4rpx);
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
  background: rgba(0, 0, 0, 0.92);
  border-radius: 46rpx;
  padding: 10rpx;
  box-shadow:
    0 10rpx 22rpx rgba(0, 0, 0, 0.6),
    0 4rpx 10rpx rgba(255, 215, 0, 0.25);
  width: 100%;
  border: 3rpx solid rgba(179, 124, 0, 0.9);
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
  background: transparent;
}

.channel-option-active {
  background: linear-gradient(145deg, #333333 0%, #111111 60%, #000000 100%);
  box-shadow:
    0 8rpx 18rpx rgba(0, 0, 0, 0.7),
    inset 0 2rpx 0 rgba(255, 255, 255, 0.25);
}

.channel-option-icon {
  width: 40rpx;
  height: 40rpx;
}

.channel-option-text {
  font-size: 28rpx;
  font-weight: 600;
  color: #f3b416;
  text-shadow: 0 2rpx 4rpx rgba(0, 0, 0, 0.6);
}

.channel-option-active .channel-option-text {
  color: #ffeaa0;
}

.amount-card .amount-row {
  display: flex;
  align-items: center;
  position: relative;
  z-index: 1;
}

.currency-symbol {
  font-size: 40rpx;
  font-weight: 600;
  color: #f3b416;
  margin-right: 12rpx;
  text-shadow: 0 2rpx 4rpx rgba(179, 124, 0, 0.3);
}

.amount-input {
  flex: 1;
  font-size: 44rpx;
  font-weight: 600;
  color: #f3b416;
  background: transparent;
  border: none;
  outline: none;
  text-shadow: 0 2rpx 4rpx rgba(179, 124, 0, 0.3);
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

.info-input-row {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.info-input-row .info-input {
  flex: 1;
  min-width: 0;
  text-align: left;
}

.info-input-row .info-input.number {
  width: 120rpx;
  flex: none;
  text-align: center;
}

.info-unit {
  font-size: 28rpx;
  color: #606266;
}

.info-link {
  font-size: 26rpx;
  color: #409eff;
  flex-shrink: 0;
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
  border-radius: 52rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
  /* 金色描边 + 3D */
  border: 3rpx solid rgba(179, 124, 0, 0.85);
  font-size: 32rpx;
  font-weight: 600;
  box-shadow:
    0 12rpx 22rpx rgba(0, 0, 0, 0.18),
    0 6rpx 12rpx rgba(255, 215, 0, 0.20),
    inset 0 2rpx 0 rgba(255, 255, 255, 0.35),
    inset 0 -6rpx 10rpx rgba(0, 0, 0, 0.12);
  position: relative;
  overflow: hidden;
}

.btn::after {
  /* 顶部高光，增强立体感 */
  content: '';
  position: absolute;
  left: -10%;
  top: -50%;
  width: 120%;
  height: 80%;
  background: radial-gradient(circle at 30% 40%, rgba(255,255,255,0.45) 0%, rgba(255,255,255,0) 60%);
  transform: rotate(-6deg);
  pointer-events: none;
}

.btn-generate {
  background: #000000;
  color: #f3b416;
}

.btn-generate[disabled] {
  background: #222222;
  color: rgba(243, 180, 22, 0.6);
  opacity: 0.9;
  border-color: rgba(179, 124, 0, 0.35);
}

.btn-save {
  background: linear-gradient(135deg, #67c23a 0%, #85ce61 100%);
  color: #ffffff;
}

.btn-save[disabled] {
  background: #e4e7ed;
  color: #c0c4cc;
  border-color: rgba(179, 124, 0, 0.25);
  box-shadow: none;
}

.btn[disabled]::after {
  opacity: 0.25;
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
  /* 金色收款面板：渐变底色 + 描边 + 3D 立体效果 */
  background: linear-gradient(145deg, #fff6cc 0%, #ffd86a 38%, #f3b416 100%);
  border: 4rpx solid rgba(179, 124, 0, 0.85);
  border-radius: 28rpx;
  padding: 24rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  /* 3D：外阴影 + 金色光晕 + 内高光/内阴影 */
  box-shadow:
    0 14rpx 26rpx rgba(0, 0, 0, 0.18),
    0 8rpx 14rpx rgba(255, 215, 0, 0.22),
    inset 0 2rpx 0 rgba(255, 255, 255, 0.9),
    inset 0 -6rpx 12rpx rgba(140, 90, 0, 0.22);
  min-height: 445rpx;
  box-sizing: border-box;
  position: relative;
  overflow: hidden;
}

.qr-card::before {
  /* 顶部高光，让“金属”更立体 */
  content: '';
  position: absolute;
  left: -10%;
  top: -40%;
  width: 120%;
  height: 60%;
  background: radial-gradient(circle at 30% 40%, rgba(255, 255, 255, 0.65) 0%, rgba(255, 255, 255, 0) 60%);
  transform: rotate(-6deg);
  pointer-events: none;
}

.qr-card::after {
  /* 细描边（内描边）增强层次 */
  content: '';
  position: absolute;
  inset: 6rpx;
  border-radius: 22rpx;
  border: 2rpx solid rgba(255, 255, 255, 0.45);
  pointer-events: none;
}

.qr-image,
.qr-canvas {
  width: 390rpx;
  height: 390rpx;
  border-radius: 12rpx;
  flex-shrink: 0;
  /* 让二维码块“嵌入”金色面板一点点 */
  box-shadow:
    0 10rpx 18rpx rgba(0, 0, 0, 0.12),
    inset 0 1rpx 0 rgba(255, 255, 255, 0.7);
}

.qr-placeholder {
  width: 390rpx;
  height: 390rpx;
  border-radius: 12rpx;
  background: rgba(255, 255, 255, 0.55);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow:
    0 10rpx 18rpx rgba(0, 0, 0, 0.12),
    inset 0 1rpx 0 rgba(255, 255, 255, 0.7);
}

.qr-placeholder-text {
  font-size: 26rpx;
  color: #909399;
}

.qr-tip {
  margin-top: 16rpx;
  font-size: 24rpx;
  color: rgba(90, 60, 0, 0.9);
  text-align: center;
  min-height: 36rpx;
}

.qr-card-expired .qr-image-expired {
  opacity: 0.5;
  filter: grayscale(1);
}

.qr-card-expired .qr-tip {
  color: #f56c6c;
}

/* 支付成功状态：绿色勾 + 买家已支付 */
.qr-card-paid .qr-image,
.qr-card-paid .qr-canvas {
  opacity: 0.85;
}
.qr-paid-overlay {
  position: absolute;
  left: 0;
  right: 0;
  top: 0;
  bottom: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.75);
  border-radius: 24rpx;
}
.qr-paid-icon {
  width: 88rpx;
  height: 88rpx;
  line-height: 88rpx;
  text-align: center;
  font-size: 56rpx;
  font-weight: bold;
  color: #fff;
  background: #67c23a;
  border-radius: 50%;
  margin-bottom: 16rpx;
  box-shadow: 0 4rpx 12rpx rgba(103, 194, 58, 0.4);
}
.qr-paid-text {
  font-size: 32rpx;
  font-weight: 600;
  color: #67c23a;
}
.qr-card-paid .qr-tip {
  color: #67c23a;
}

/* 海报预览遮罩 */
.poster-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.7);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 999;
}

.poster-dialog {
  width: 88%;
  max-width: 720rpx;
  max-height: 86vh;
  background: #111111;
  border-radius: 24rpx;
  padding: 24rpx 24rpx 32rpx;
  box-shadow: 0 12rpx 28rpx rgba(0, 0, 0, 0.8);
  display: flex;
  flex-direction: column;
  align-items: center;
  overflow-y: auto;
}

.poster-image {
  width: 100%;
  border-radius: 18rpx;
  background: #ffffff;
}

.poster-actions {
  display: flex;
  flex-direction: row;
  gap: 20rpx;
  margin-top: 24rpx;
  width: 100%;
}

.poster-btn-cancel {
  background: #333333;
  color: #f3f3f3;
}

.poster-btn-save {
  background: #000000;
  color: #f3b416;
}

.poster-tip {
  margin-top: 16rpx;
  font-size: 24rpx;
  color: #e0e0e0;
  text-align: center;
}
</style>

