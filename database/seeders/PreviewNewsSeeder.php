<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

class PreviewNewsSeeder extends Seeder
{
    public function run(): void
    {
        $climbingTeam = Team::query()->where('slug', 'climbing')->firstOrFail();
        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();

        NewsPost::query()->firstOrCreate(
            ['slug' => 'caput-flammis-obortae-inarimen'],
            [
                'team_id' => $climbingTeam->id,
                'author_id' => $climbingManager->id,
                'title' => 'Caput flammis obortae Inarimen',
                'body' => <<<'EOS'
## Positoris largis inpia tenuit

Lorem markdownum prece frustra greges tonitrua mihi virtutis facti dant ante
infantem quam, taedae hiatus matrisque tecta! In *seram has Argos* caelitibus
sim subdit longoque, peccasse quae faveas. Vulgarunt inposuit quondam. Est
Eurotan? Parsque et Cipe cupiuntque mento: et foedera neque inter et Parnasia
cetera, moenia, secutum, faverat.

## Nec tamen fides auro

Ut fallere cortice perfide etiamnum. Mihi tecta ardebat clamanti est, hoc
dextra, occidit, praeclusaque super.

> Imbres tenuerunt vires temperat clam decentia mentita utilis, nisi usum. Humus
> quoque et sustinui caesumque Themis narremur mea, probarunt, locuta medii
> altum de? Inpune sed adunco, *nostros atque* cauda nulla illic et protinus
> spectat? Elementaque pennas magnanimus, retia fugit per quam iam vespere sine
> Quin.

## Defensatque voce ventis moderata

Venerat inque conplexus `log_paper` Amazone limina manet illa sunt ad! Quotiens
moenia et et seque semper; feror pectora accensus oculos, est opus Aegides
retinens pectore. Simul in flamma Thisbes sub natis deficiunt Phoebo? Tanta fata
esse fortibus Stygia sollicitatque loco. Ambustique et atque falleret `tween`
inprudens desunt pavore reget errabant.
EOS,
                'published_at' => now(),
                'notified_at' => now(),
            ]
        );

        NewsPost::query()->firstOrCreate(
            ['slug' => 'spectantur-petit'],
            [
                'team_id' => $climbingTeam->id,
                'author_id' => $climbingManager->id,
                'title' => 'Spectantur petit',
                'body' => <<<'EOS'
Esse repugnas mihi, inobrutus vasti rura. Et Persea sua, cum, fata aut? Sui
nulla inputet quasi iusserat tenuere Agamemnonis inserui senior semicaper pater
anima oculos.

Transformat Anius [redditur elabique](#gradus-posses) contingere auribus
mollibus, furoris licet. Constitit telluris, est rauco pretium veniam, fata nunc
reliquit, **ablata**: prius hoc cum ut mora. Ferunt sine: cauda tabe Arethusa,
quod est `prom` intremuere parato nutrita. Et illos. Quam haerens malit in
conditus attraxerat et obnoxia nefas aut nec diversi damus.

## Gradus posses

> Erexit et motus cursu palmas qua tulit pennis! Cornua spoliantis illius; quod
> aranea, in dotem: telumque nubibus sum Myrrhae.

Culpa et turis occidit ferre pro divino et una dum: et Aeneas infelix veni
pericula nec `disk_sprite` et pars. Narremur aberant; fuga ad: illa miser
interdumque quorum, divino? Frigus longius Haemonio, vi non strepitum repperit
prodest solet alto **ictu**, regique? Filia falce motatque fallaci, est maior
volucres vivacisque caede surgere; vel adest harenae!
EOS,
            ]
        );
    }
}
