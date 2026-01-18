# Live2D 模型目录

在此目录下放置 Live2D 模型文件。

## 目录结构

```
live2d/
└── default/           # 默认模型目录
    ├── model.json     # 模型配置文件 (必需，也可能是 .model3.json)
    ├── *.moc3         # 模型文件
    ├── *.physics3.json
    └── textures/      # 贴图目录
        └── *.png
```

## 获取免费 Live2D 模型

### 方式一：Live2D 官方示例模型

1. 访问 https://www.live2d.com/download/sample-data/
2. 下载 Cubism SDK Sample Models
3. 解压后将模型文件夹复制到 `default/` 目录

### 方式二：GitHub 开源模型

```bash
# 示例：下载 Shizuku 模型
cd assets/live2d/default/
curl -L -o shizuku.zip "https://cdn.jsdelivr.net/gh/AzurLaneTools/moe-moe-secretary@master/live2d_shizuku.zip"
unzip shizuku.zip
```

### 方式三：使用在线模型（测试用）

修改 `index.php` 中的 `modelUrl` 为在线地址：
```javascript
const modelUrl = 'https://cdn.jsdelivr.net/gh/guansss/pixi-live2d-display/test/assets/shizuku/shizuku.model.json';
```

## 注意事项

1. 系统默认加载 `default/model.json` 或 `default/*.model3.json` 文件
2. 支持 Cubism 2.x 和 Cubism 4.x 格式的模型
3. 确保模型文件路径和引用正确
4. 模型文件较大时，首次加载可能需要几秒钟
2. 模型文件需要是 **Live2D Cubism 4.x** 格式
3. 确保模型包含以下参数用于口型同步:
   - `ParamMouthOpenY` - 嘴巴开合

## 免费模型获取

- [Live2D 官方免费模型](https://www.live2d.com/download/sample-data/)
- [GitHub Live2D 模型仓库](https://github.com/topics/live2d-model)

## 自定义模型路径

可在管理后台 → 形象配置 中更改默认模型路径。
