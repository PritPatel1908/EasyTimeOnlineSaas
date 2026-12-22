@echo off
cd /d "E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas"
"C:\Program Files\PHP\v8.3\php.exe" artisan queue:work database_tenant --queue=tenant,notifications,import,export,activity-log,processing,low --sleep=3 --tries=3 --timeout=3600
