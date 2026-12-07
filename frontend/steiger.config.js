import { defineConfig } from 'steiger'
import fsd from '@feature-sliced/steiger-plugin'

/**
 * Проверка архитектуры по Feature-Sliced Design.
 * Запуск: npm run lint:fsd
 *
 * Проект использует упрощённую раскладку FSD из учебного стартера:
 * слой shared имеет общий index.ts, а внутри слайсов нет обязательных
 * сегментов ui/model/api. Эти правила отключаем осознанно, чтобы линтер
 * проверял главное — запрещённые импорты между слоями.
 */
export default defineConfig([
  ...fsd.configs.recommended,
  {
    files: ['./src/**'],
    rules: {
      'fsd/no-layer-public-api': 'off',
      'fsd/no-reserved-folder-names': 'off',
      'fsd/no-segmentless-slices': 'off',
      'fsd/segments-by-purpose': 'off',
    },
  },
])
