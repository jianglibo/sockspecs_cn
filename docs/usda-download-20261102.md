# USDA 食物营养数据（本地下载）

来源：https://fdc.nal.usda.gov/download-datasets/
授权说明：https://fdc.nal.usda.gov/api-guide/ （CC0 1.0）


本地目录：`/home/jianglibo/sockspecs-cn/.local/food-data/usda/`。

| 数据集 | 版本 | 食物记录 | 文件 |
|---|---|---:|---|
| Foundation Foods | 2026-10 | 424 | FoodData_Central_foundation_food_json_2026-10-29.zip |
| SR Legacy | 2018-04 | 7793 | FoodData_Central_sr_legacy_food_csv_2018-04.zip |
| FNDDS | 2021-2023 / 2024-10 release | 5432 | FoodData_Central_survey_food_json_2024-10-31.zip |

已检查 ZIP CRC 完整性；每个文件的 SHA256、实际大小、下载时间见 manifest.json。记录数按各数据库独立统计，不能当作去重后的食物总数。

Foundation 最新 CSV 包没有 food.csv / food_nutrient.csv，本次采用 JSON。SR Legacy 为完整历史参考库；FNDDS 包含食用状态下的食品和菜肴。生熟状态、食用部分、营养单位必须逐条核对，未知值不能按零处理。

这些原始文件位于项目 .local，已被 Git 忽略，也不在网站发布目录中。目前只下载和校验，没有导入线上搜索或修改用户记录。
