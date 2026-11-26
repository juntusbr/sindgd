UPDATE tenants
SET features = JSON_ARRAY()
WHERE features IS NULL OR JSON_VALID(features) = 0;

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'master_data')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('master_data')) = 0;

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'boletos')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('arrecadacao')) = 1
  AND JSON_CONTAINS(features, JSON_QUOTE('boletos')) = 0;

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'regions')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('master_data')) = 1
  AND JSON_CONTAINS(features, JSON_QUOTE('regions')) = 0;

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'cnaes')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('master_data')) = 1
  AND JSON_CONTAINS(features, JSON_QUOTE('cnaes')) = 0;

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'contribution_types')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('master_data')) = 1
  AND JSON_CONTAINS(features, JSON_QUOTE('contribution_types')) = 0;
