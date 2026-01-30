/**
 * API 配置文件
 * 
 * 部署说明：
 * 1. 本地开发：使用 http://localhost/uniapp/backend/api.php
 * 2. 模拟器/真机测试：使用虚拟机的 IP 地址，例如 http://192.168.1.100/uniapp/backend/api.php
 * 3. 生产环境：使用实际域名，例如 https://your-domain.com/uniapp/backend/api.php
 * 
 * 如何获取虚拟机 IP：
 * - Linux: ifconfig 或 ip addr
 * - 宝塔面板: 面板设置 -> 面板地址
 * - Windows: ipconfig
 */

// 开发环境配置
const isDev = true // 开发时设为 true，生产环境设为 false

// API 基础地址配置
// ⚠️ 注意：如果服务器上只有 backend 文件夹（没有 uniapp 目录），使用下面的配置
export const API_BASE = isDev 
  ? 'http://192.168.119.135/backend/api.php'  // ⚠️ 请修改为你的虚拟机 IP 地址
  : 'https://your-domain.com/backend/api.php'  // 生产环境地址

// 超时时间（毫秒）
export const API_TIMEOUT = 10000
