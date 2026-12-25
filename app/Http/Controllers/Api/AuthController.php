<?php
namespace App\Http\Controllers\Api;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class AuthController extends ApiController {
 public function register(Request $request): JsonResponse {
  $data = $request->validate([
   'name'=>['required','string','max:100'],
   'email'=>['required','email','max:150','unique:users,email'],
   'password'=>['required','confirmed',Password::min(8)],
  ]);
  $data['email'] = strtolower(trim($data['email']));
  $user = User::create([...$data,'role'=>UserRole::Customer,'last_seen_at'=>now()]);
  return $this->ok(['user'=>$this->userData($user),'token'=>$user->createToken('supportdesk')->plainTextToken],'Account created.',201);
 }
 public function login(Request $request): JsonResponse {
  $data = $request->validate(['email'=>['required','email'],'password'=>['required','string']]);
  $user = User::where('email', strtolower(trim($data['email'])))->first();
  if (! $user || ! Hash::check($data['password'], $user->password)) {
   throw ValidationException::withMessages(['email'=>['These credentials do not match our records.']]);
  }
  $user->update(['last_seen_at'=>now()]);
  return $this->ok(['user'=>$this->userData($user),'token'=>$user->createToken('supportdesk')->plainTextToken],'Welcome back.');
 }
 public function me(Request $request): JsonResponse { return $this->ok($this->userData($request->user())); }
 public function heartbeat(Request $request): JsonResponse {
  $request->user()->update(['last_seen_at'=>now()]);
  return $this->ok(['is_online'=>true]);
 }
 public function logout(Request $request): JsonResponse {
  $request->user()->currentAccessToken()?->delete();
  return $this->ok(null,'Logged out.');
 }
}
