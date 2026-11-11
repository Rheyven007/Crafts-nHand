// Syntax parsing only. This does not execute PHP or validate SQL/database behavior.
const fs=require('fs'),path=require('path'),Engine=require('php-parser');
const parser=new Engine({parser:{phpVersion:'8.2',suppressErrors:false}});let count=0;
function walk(dir){for(const name of fs.readdirSync(dir)){if(['node_modules','.runtime','storage'].includes(name))continue;const file=path.join(dir,name);if(fs.statSync(file).isDirectory())walk(file);else if(file.endsWith('.php')){try{parser.parseCode(fs.readFileSync(file,'utf8'),file);count++;}catch(error){console.error(file,error.message);process.exitCode=1;}}}}
walk(path.resolve(__dirname,'..'));console.log(count+' PHP source files parsed. Run PHP/MySQL acceptance tests separately.');
