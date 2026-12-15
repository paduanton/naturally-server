<?php
declare(strict_types=1);
namespace App\Modules\Identity\Http;
use App\Modules\Identity\Application\DirectoryInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
final class DirectoryRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    protected function prepareForValidation(): void
    {
        $this->merge(StrictReadQuery::validate($this,['page','per_page','sort','q']));
    }
    public function rules(): array
    {
        return ['q'=>['sometimes','nullable','string','max:100'],'page'=>['sometimes','regex:/\A[1-9][0-9]*\z/D','integer','min:1','max:10000'],'per_page'=>['sometimes','regex:/\A[1-9][0-9]*\z/D','integer','min:1','max:100'],'sort'=>['sometimes','string',Rule::in(['username','name','-username','-name'])]];
    }
    public function inputData(): DirectoryInput
    {
        $data = $this->validated();
        return new DirectoryInput((int)($data['page']??1),(int)($data['per_page']??20),$data['sort']??'username',$data['q']??'');
    }
}
