Set-Location (Split-Path $PSScriptRoot -Parent)
$uploadDirectory = Join-Path (Get-Location) 'storage/upload-tmp'
New-Item -ItemType Directory -Force -Path $uploadDirectory | Out-Null
& C:\xampp\php\php.exe -d display_errors=0 -d log_errors=1 -d "upload_tmp_dir=$uploadDirectory" -S 127.0.0.1:8080 -t public
