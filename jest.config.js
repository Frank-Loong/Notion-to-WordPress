module.exports = {
  // 测试环境
  testEnvironment: 'jsdom',

  // 根目录
  rootDir: '.',

  // 测试文件匹配模式（使用跨平台正则，避免 Windows/隐藏目录路径下 glob 失配）
  testRegex: 'src[/\\\\].*\\.(test|spec)\\.(ts|js)$',

  // 模块文件扩展名
  moduleFileExtensions: ['ts', 'js', 'json'],

  // 转换配置
  transform: {
    '^.+\\.ts$': 'babel-jest',
  },

  // 覆盖率配置
  collectCoverage: false,
  collectCoverageFrom: [
    'src/**/*.{ts,js}',
    '!src/**/*.d.ts',
    '!src/**/__tests__/**',
    '!src/**/*.test.{ts,js}',
    '!src/**/*.spec.{ts,js}',
  ],
  coverageDirectory: 'coverage',
  coverageReporters: ['text', 'lcov', 'html'],

  // 忽略模式
  testPathIgnorePatterns: ['/node_modules/', '/build/', '/assets/dist/'],

  // 模块路径忽略模式
  modulePathIgnorePatterns: ['<rootDir>/build/', '<rootDir>/assets/dist/'],

  // 清除模拟
  clearMocks: true,

  // 恢复模拟
  restoreMocks: true,

  // 详细输出
  verbose: true,
};
