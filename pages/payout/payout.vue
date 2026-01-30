<template>
  <view class="container">
    <!-- 代付信息卡片 -->
    <view class="card">
      <view class="card-header">
        <text class="card-title">代付信息</text>
      </view>
      <view class="card-body">
        <!-- 代付方式：支付宝 / 银行卡 -->
        <view class="form-item">
          <text class="form-label">代付方式</text>
          <view class="payout-type-wrap">
            <view
              v-for="(item, idx) in payoutTypes"
              :key="item.value"
              :class="['payout-type-option', payoutTypeIndex === idx && 'payout-type-active']"
              @click="payoutTypeIndex = idx"
            >
              <text class="payout-type-icon">{{ item.value === 'alipay' ? '💙' : '🏦' }}</text>
              <text class="payout-type-text">{{ item.label }}</text>
            </view>
          </view>
        </view>
        <view class="form-item">
          <text class="form-label">代付金额</text>
          <view class="amount-input-wrapper">
            <text class="currency-symbol">¥</text>
            <input class="amount-input" v-model="amount" type="digit" placeholder="0.00" />
          </view>
        </view>
        <view class="form-item">
          <text class="form-label">收款人姓名</text>
          <input class="form-input" v-model="accountName" placeholder="请输入真实姓名" />
        </view>
        <view class="form-item">
          <text class="form-label">{{ payoutTypeIndex === 0 ? '支付宝账号' : '银行卡号' }}</text>
          <input
            class="form-input"
            v-model="accountNo"
            :placeholder="payoutTypeIndex === 0 ? '支付宝账号/手机号/邮箱' : '请输入银行卡号'"
          />
        </view>
        <view class="form-item" v-if="payoutTypeIndex === 1">
          <text class="form-label">开户行（可选）</text>
          <input class="form-input" v-model="bankName" placeholder="请输入开户行名称" />
        </view>
      </view>
    </view>
    
    <!-- 提交按钮 -->
    <button class="btn-submit" @click="submitPayout">提交代付</button>
    
    <!-- 代付说明 -->
    <view class="tip-card">
      <view class="tip-header">
        <text class="tip-icon">⚠️</text>
        <text class="tip-title">代付说明</text>
      </view>
      <view class="tip-content">
        <text class="tip-item">1. 支持支付宝代付、银行卡代付，请选择对应方式并填写正确账号</text>
        <text class="tip-item">2. 支付宝账号可为手机号/邮箱/支付宝账号，姓名需与实名一致</text>
        <text class="tip-item">3. 代付将实时到账，请谨慎操作；代付记录可在账单中查看</text>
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
      accountName: '',
      accountNo: '',
      bankName: '',
      payoutTypes: [
        { value: 'alipay', label: '支付宝代付' },
        { value: 'bank', label: '银行卡代付' }
      ],
      payoutTypeIndex: 0
    }
  },
  computed: {
    payoutType() {
      return this.payoutTypes[this.payoutTypeIndex].value
    }
  },
  methods: {
    async submitPayout() {
      if (!this.amount || !this.accountName || !this.accountNo) {
        uni.showToast({ title: '请完整填写代付信息', icon: 'none' })
        return
      }
      const amount = parseFloat(this.amount)
      if (isNaN(amount) || amount <= 0) {
        uni.showToast({ title: '金额必须大于0', icon: 'none' })
        return
      }
      try {
        await request('payout', {
          type: this.payoutType,
          amount: amount,
          account_name: this.accountName,
          account_no: this.accountNo,
          bank_name: this.bankName || ''
        })
        uni.showToast({ title: '提交成功', icon: 'success' })
        this.amount = ''
        this.accountName = ''
        this.accountNo = ''
        this.bankName = ''
      } catch (e) {}
    }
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

.payout-type-wrap {
  display: flex;
  flex-direction: row;
  gap: 20rpx;
}

.payout-type-option {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10rpx;
  padding: 24rpx;
  background: #f5f7fa;
  border-radius: 16rpx;
  border: 2rpx solid transparent;
}

.payout-type-active {
  background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
  border-color: rgba(255, 255, 255, 0.5);
}

.payout-type-icon {
  font-size: 36rpx;
}

.payout-type-text {
  font-size: 28rpx;
  font-weight: 600;
  color: #606266;
}

.payout-type-active .payout-type-text {
  color: #ffffff;
}

.form-label {
  display: block;
  font-size: 28rpx;
  color: #606266;
  margin-bottom: 16rpx;
  font-weight: 500;
}

.amount-input-wrapper {
  display: flex;
  align-items: center;
  background: #f5f7fa;
  border-radius: 12rpx;
  padding: 24rpx;
  border: 1rpx solid #e4e7ed;
}

.currency-symbol {
  font-size: 40rpx;
  font-weight: 600;
  color: #303133;
  margin-right: 16rpx;
}

.amount-input {
  flex: 1;
  font-size: 48rpx;
  font-weight: 600;
  color: #303133;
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
}

.form-input:focus {
  border-color: #409eff;
  background: #ffffff;
}

.btn-submit {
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
</style>
