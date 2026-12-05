<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
class ProfileController extends Controller {
 public function setup(Request $r){
  $user=$r->user();
  $current=filled($user->course)&&$user->course!=='__other__'?$user->course:null;
    $courses=config('courses', config('app.courses', []));
  if($current&&!array_key_exists($current,$courses))$courses[$current]=$current;
  $selectedCourse=old('course',$current);
  return view('auth.profile',compact('courses','selectedCourse'));
 }
 public function show(Request $r){
  $u=$r->user()->load('organization');
  return view('account.profile',compact('u'));
 }
 public function save(Request $r){
  $u=$r->user();
  $v=$r->validate(['last_name'=>'nullable|string|max:60','first_name'=>'nullable|string|max:60','middle_initial'=>'nullable|string|max:10','suffix'=>'nullable|string|max:20','name'=>'nullable|string|max:120','account_type'=>['required',Rule::in(['student','employee','guardian'])],'student_id'=>['nullable','required_if:account_type,student','string','max:40',Rule::unique('users')->ignore($u->id)],'course'=>'nullable|required_if:account_type,student|string|max:100','year_level'=>'nullable|required_if:account_type,student|string|max:30','office'=>'nullable|required_if:account_type,employee|string|max:120','employee_id'=>'nullable|required_if:account_type,employee|string|max:40','ward_name'=>'nullable|required_if:account_type,guardian|string|max:120','ward_student_id'=>'nullable|required_if:account_type,guardian|string|max:40','phone'=>'nullable|string|max:30','avatar'=>'nullable|image|max:2048']);
  $name=$this->formatName($v['last_name']??null,$v['first_name']??null,$v['middle_initial']??null,$v['suffix']??null);
  if(!filled($name))$name=filled($v['name']??null)?trim($v['name']):$u->name;
  $v['name']=mb_strtoupper($name);
  if(($v['course']??null)==='__other__'){
   $v['course']=$r->validate(['other_course'=>'required|string|max:100|not_in:__other__'],[],['other_course'=>'course'])['other_course'];
  }
  $isOtherCourse=($r->input('course')??null)==='__other__';
  if(($v['course']??null)==='__other__'){
   $v['course']=$r->validate(['other_course'=>'required|string|max:100|not_in:__other__'],[],['other_course'=>'course'])['other_course'];
  }
    $courses=config('courses', config('app.courses', []));
    $validCourses=array_key_exists($v['course']??'', $courses)||in_array($v['course']??null, $courses, true);
    if(filled($v['course'])&&!$isOtherCourse&&!$validCourses&&$v['course']!==$u->course){
   $v['course']=$u->course;
  }
  if(filled($v['course']))$v['course']=trim($v['course']);
  if(filled($v['student_id']))$v['student_id']=mb_strtoupper(trim($v['student_id']));
  if(filled($v['office']))$v['office']=mb_strtoupper(trim($v['office']));
  unset($v['last_name'],$v['first_name'],$v['middle_initial'],$v['suffix'],$v['avatar'],$v['other_course']);
  if($r->hasFile('avatar'))$v['avatar']=$r->file('avatar')->store('avatars','public');
  $u->update([...$v,'profile_complete'=>true]);return redirect('/home')->with('success','Profile saved.');
 }
 private function formatName(?string $last,?string $first,?string $middle,?string $suffix):string{
  $parts=[];
  if(filled($last))$parts[]=trim($last);
  if(filled($first))$parts[]=trim($first);
  if(filled($middle))$parts[]=mb_strtoupper(trim($middle));
  if(filled($suffix))$parts[]=trim($suffix);
  return implode(' ',$parts);
 }
 public function settings(Request $r){
  $r->validate(['current_password'=>'nullable|required_with:password|current_password','password'=>'nullable|min:10|confirmed','two_factor'=>'nullable|boolean']);
  $u=$r->user();
  if($r->filled('password'))$u->password=$r->password;
  if($r->boolean('two_factor')&&!$u->hasVerifiedEmail())return back()->withErrors(['two_factor'=>'Verify your email before enabling sign-in codes.']);
  $u->two_factor=$r->boolean('two_factor');
  $u->preferences=['email'=>$r->boolean('email_notifications'),'in_app'=>$r->boolean('in_app_notifications')];
  $u->save();return back()->with('success','Settings saved.');
 }
}
