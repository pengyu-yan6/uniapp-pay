<template>
  <view class="container">
    <view class="title">注册账号</view>

    <view class="form">
      <input
        class="input"
        v-model="mobile"
        placeholder="手机号"
      />
      <input
        class="input"
        v-model="password"
        placeholder="密码"
        password
      />
      <view class="sms-row">
        <input
          class="input sms"
          v-model="smsCode"
          placeholder="短信验证码"
        />
        <button
          class="btn-sms"
          :disabled="smsCountdown>0"
          @click="sendSms"
        >
          {{ smsCountdown>0 ? smsCountdown + 's' : '获取验证码' }}
        </button>
      </view>

      <button class="btn-primary" @click="onRegister">
        注册并登录
      </button>

      <!-- 已有账号，去登录 -->
      <view class="login-link" @click="goLogin">
        <text class="login-text">已有账号，去登录</text>
      </view>
      
      <!-- 调试信息 -->
      <view class="debug-info" v-if="debugInfo">
        <text class="debug-title">调试信息：</text>
        <text class="debug-text">{{ debugInfo }}</text>
      </view>
    </view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'
import { API_BASE } from '@/utils/config.js'

export default {
  data() {
    return {
      mobile: '',
      password: '',
      smsCode: '',
      smsCountdown: 0,
      timer: null,
      debugInfo: ''
    }
  },
  onLoad() {
    this.debugInfo = `API地址: ${API_BASE}`
    console.log('API_BASE:', API_BASE)
  },
  methods: {
    async request(action, data) {
      try {
        return await request(action, data, 'POST', false)
      } catch (err) {
        console.error('Request Error:', err)
        if (err.errMsg) {
          this.debugInfo = `错误: ${err.errMsg}`
        } else if (err.msg) {
          this.debugInfo = `错误: ${err.msg}`
        }
        throw err
      }
    },
    async sendSms() {
      if (!this.mobile) {
        uni.showToast({ title: '请输入手机号', icon: 'none' })
        return
      }
      if (!/^1[3-9]\d{9}$/.test(this.mobile)) {
        uni.showToast({ title: '手机号格式不正确', icon: 'none' })
        return
      }
      
      this.debugInfo = '正在发送验证码...'
      try {
        const data = await this.request('send_sms', { mobile: this.mobile, scene: 'register' })
        this.debugInfo = data.code ? `验证码（测试）: ${data.code}` : '验证码已发送到手机，请查收'
        this.smsCountdown = 60
        this.timer && clearInterval(this.timer)
        this.timer = setInterval(() => {
          if (this.smsCountdown <= 0) {
            clearInterval(this.timer)
            this.timer = null
          } else {
            this.smsCountdown--
          }
        }, 1000)
        if (data.code) {
          uni.showToast({ title: `验证码（测试）: ${data.code}`, icon: 'none', duration: 5000 })
        } else {
          uni.showToast({ title: '验证码已发送到手机，请查收', icon: 'success' })
        }
      } catch (e) {
        console.error('Send SMS Error:', e)
      }
    },
    async onRegister() {
      if (!this.mobile || !this.password || !this.smsCode) {
        uni.showToast({ title: '请填写完整注册信息', icon: 'none' })
        return
      }
      try {
        const data = await this.request('register', {
          mobile: this.mobile,
          password: this.password,
          sms_code: this.smsCode
        })
        uni.setStorageSync('token', data.token)
        uni.reLaunch({ url: '/pages/index/index' })
      } catch (e) {
        console.error('Register Error:', e)
      }
    },
    goLogin() {
      uni.navigateBack()
    }
  },
  onUnload() {
    this.timer && clearInterval(this.timer)
  }
}
</script>

<style>
.container {
  padding: 40rpx;
  min-height: 100vh;
  background-color: #f5f5f5;
  box-sizing: border-box;
}
.title {
  font-size: 40rpx;
  font-weight: bold;
  margin-bottom: 40rpx;
  text-align: center;
  color: #333;
}

.form {
  display: flex;
  flex-direction: column;
  width: 100%;
}
.input {
  width: 100%;
  height: 88rpx;
  background: #fff;
  padding: 0 24rpx;
  border-radius: 8rpx;
  margin-bottom: 30rpx;
  border: 1px solid #e4e7ed;
  box-sizing: border-box;
  font-size: 28rpx;
  color: #333;
}
.input::placeholder {
  color: #909399;
}
.sms-row {
  display: flex;
  flex-direction: row;
  align-items: center;
  width: 100%;
  margin-bottom: 30rpx;
}
.sms-row .sms {
  flex: 1;
  height: 88rpx;
  background: #fff;
  padding: 0 24rpx;
  border-radius: 8rpx;
  border: 1px solid #e4e7ed;
  box-sizing: border-box;
  font-size: 28rpx;
  color: #333;
  margin-bottom: 0;
}
.btn-sms {
  margin-left: 20rpx;
  padding: 0 30rpx;
  height: 88rpx;
  line-height: 88rpx;
  background: #409eff;
  color: #fff;
  border-radius: 8rpx;
  font-size: 26rpx;
  border: none;
  white-space: nowrap;
  flex-shrink: 0;
}
.btn-sms:disabled {
  background: #c0c4cc;
  color: #fff;
}
.btn-primary {
  width: 100%;
  height: 88rpx;
  line-height: 88rpx;
  background: #409eff;
  color: #fff;
  border-radius: 8rpx;
  text-align: center;
  margin-top: 20rpx;
  border: none;
  font-size: 32rpx;
  font-weight: 500;
}

/* 登录链接 */
.login-link {
  text-align: center;
  margin-top: 20rpx;
}
.login-text {
  color: #909399;
  font-size: 26rpx;
}

/* 调试信息 */
.debug-info {
  margin-top: 30rpx;
  padding: 20rpx;
  background: #fff3cd;
  border-radius: 8rpx;
  border: 1px solid #ffc107;
}
.debug-title {
  font-weight: bold;
  color: #856404;
  display: block;
  margin-bottom: 10rpx;
}
.debug-text {
  font-size: 24rpx;
  color: #856404;
  line-height: 1.6;
  white-space: pre-wrap;
  word-break: break-all;
}
</style>
