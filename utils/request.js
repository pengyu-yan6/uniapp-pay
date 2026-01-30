/**
 * 统一请求工具
 */
import { API_BASE, API_TIMEOUT } from './config.js'

/**
 * 发起 API 请求
 * @param {string} action - 接口动作
 * @param {object} data - 请求数据
 * @param {string} method - 请求方法 GET/POST
 * @param {boolean} needAuth - 是否需要登录认证
 * @returns {Promise}
 */
export function request(action, data = {}, method = 'POST', needAuth = true) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync('token')
    
    // 构建请求配置
    const config = {
      url: method === 'GET' ? `${API_BASE}?action=${action}` : API_BASE,
      method: method,
      timeout: API_TIMEOUT,
      data: method === 'GET' ? data : { action, ...data },
      header: {}
    }

    // 让 PHP 能稳定读取到参数：优先使用 x-www-form-urlencoded
    if (method !== 'GET') {
      config.header['Content-Type'] = 'application/x-www-form-urlencoded'
    }
    
    // 添加认证头
    if (needAuth && token) {
      config.header.Authorization = 'Bearer ' + token
    }
    
    uni.request({
      ...config,
      success: (res) => {
        console.log(`[API] ${action} Response:`, res)
        
        if (res.statusCode === 200) {
          // 兼容后端返回非 JSON（比如 404/错误页的 HTML）
          if (typeof res.data === 'string') {
            const snippet = res.data.slice(0, 180)
            const msg = `返回非JSON：${snippet}`
            console.error(`[API] ${action} Non-JSON Response:`, res.data)
            uni.showToast({ title: '请求失败（非JSON返回）', icon: 'none', duration: 3000 })
            reject({ msg, raw: res.data })
            return
          }

          if (res.data && res.data.code === 0) {
            resolve(res.data.data)
          } else if (res.data.code === 401) {
            // 未登录，跳转到登录页
            uni.reLaunch({ url: '/pages/login/login' })
            reject(res.data)
          } else {
            const msg = res.data?.msg || '请求失败'
            console.error(`[API] ${action} Error:`, res.data)
            uni.showToast({ title: msg, icon: 'none', duration: 3000 })
            reject(res.data)
          }
        } else {
          const errorMsg = `服务器错误 (${res.statusCode})`
          console.error(`[API] ${action} HTTP Error:`, res)
          uni.showToast({ title: errorMsg, icon: 'none', duration: 3000 })
          reject({ code: res.statusCode, msg: errorMsg })
        }
      },
      fail: (err) => {
        console.error(`[API] ${action} Network Error:`, err)
        let errorMsg = '网络错误'
        
        if (err.errMsg) {
          if (err.errMsg.includes('timeout')) {
            errorMsg = '请求超时，请检查网络连接'
          } else if (err.errMsg.includes('fail')) {
            errorMsg = '无法连接到服务器\n请检查：\n1. 服务器地址是否正确\n2. 服务器是否运行\n3. 防火墙设置'
          } else {
            errorMsg = err.errMsg
          }
        }
        
        uni.showToast({ 
          title: errorMsg, 
          icon: 'none', 
          duration: 3000 
        })
        reject(err)
      }
    })
  })
}
