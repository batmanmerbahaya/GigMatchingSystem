<?php

namespace Database\Seeders;

use App\Enums\ApplicationStage;
use App\Enums\JobCategory;
use App\Enums\PayType;
use App\Enums\Reason;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Comment;
use App\Models\Job;
use App\Models\Location;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Locations plus demo data for local development.
 *
 * Demo logins, password Password123 for all:
 *   employer@example.com   Rosli Hassan, Contract Entity (business)
 *   employer2@example.com  Aisyah Rahman, Contract Entity (individual)
 *   worker@example.com     Nurul Aina, Gig Worker
 *   worker2@example.com    Hafiz Kamal, Gig Worker
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(LocationSeeder::class);

        $password = Hash::make('Password123');

        $employer = User::factory()->business('Kopitiam Jasin Enterprise')->create([
            'name' => 'Rosli Hassan', 'email' => 'employer@example.com',
            'password' => $password, 'phone_number' => '012-3456789',
        ]);
        $employer2 = User::factory()->contractEntity()->create([
            'name' => 'Aisyah Rahman', 'email' => 'employer2@example.com',
            'password' => $password, 'phone_number' => '017-2223344',
        ]);
        $worker = User::factory()->gigWorker()->create([
            'name' => 'Nurul Aina', 'email' => 'worker@example.com',
            'password' => $password, 'phone_number' => '013-9876543',
        ]);
        $worker->gigWorker()->update([
            'bio' => 'Final year student at UiTM Jasin. I have worked as a part-time barista and event crew, and I design posters on the side. Free on weekends and most evenings.',
        ]);
        $worker2 = User::factory()->gigWorker()->create([
            'name' => 'Hafiz Kamal', 'email' => 'worker2@example.com',
            'password' => $password, 'phone_number' => '019-5556677',
        ]);
        $worker2->gigWorker()->update([
            'bio' => 'Diploma student with my own motorcycle. I have done food delivery, warehouse packing and kenduri work. Always on time.',
        ]);

        // Open listings that appear in search.
        $open = [
            [$employer, 'Event crew for wedding reception', JobCategory::Event, 'Melaka Tengah', 120, PayType::Daily, 5, 1,
                "Our kopitiam is catering a wedding reception for about 400 guests at a dewan in Melaka Tengah.\n\n"
                ."You will set up tables and chairs in the morning, serve food and drinks during the event, then help clear up. Work is from 9 AM to 6 PM with lunch provided.\n\n"
                .'Please wear black pants and closed shoes. We provide the crew shirt.'],
            [$employer, 'Cafe kitchen helper', JobCategory::FoodAndBeverage, 'Jasin', 10, PayType::Hourly, 3, 4,
                "Our kopitiam needs an extra pair of hands in the kitchen for the breakfast and lunch rush.\n\n"
                ."You will wash and cut vegetables, plate simple dishes, keep the kitchen clean and wash dishes. The shift is 7 AM to 2 PM. No experience needed, we will show you on the first day.\n\n"
                .'A food handler certificate is a plus but not required.'],
            [$employer, 'Pasar malam stall helper', JobCategory::Retail, 'Alor Gajah', 80, PayType::Daily, 7, 2,
                "Help run our kopitiam's stall at two pasar malam around Alor Gajah, one each night. We sell packed kopi powder, kaya and kuih.\n\n"
                ."You will help set up the canopy, arrange stock, serve customers and take cash or DuitNow payments. Work is from 4 PM until the market closes, around 11 PM.\n\n"
                .'You should be comfortable talking to customers in Malay.'],
            [$employer, 'Packer for online kopi orders', JobCategory::Delivery, 'Klang', 11, PayType::Hourly, 10, 5,
                "Our kopitiam sells kopi powder and kaya online, and Klang Valley orders go out from our small store in Klang.\n\n"
                ."You will pack orders, print and stick the shipping labels, and drop the parcels at the courier counter next door each evening. The shift is 10 AM to 7 PM with a one-hour break, and you will lift boxes of up to 10 kg.\n\n"
                .'No experience needed. Please bring your IC on the first day.'],
            [$employer2, 'SPM Mathematics tutor, four sessions', JobCategory::Tutoring, 'Jasin', 200, PayType::Fixed, 4, 14,
                "Looking for a tutor to help my younger brother revise for his SPM Mathematics paper.\n\n"
                ."Four two-hour sessions at our family house in Jasin over two weeks, on days that suit you. He is weakest in algebra and graphs of functions, so please focus on past-year questions.\n\n"
                .'You should have at least an A- in SPM Mathematics. The fixed pay covers all four sessions.'],
            [$employer2, 'House cleaning after renovation', JobCategory::Cleaning, 'Johor Bahru', 350, PayType::Fixed, 6, 1,
                "My grandparents' house in Johor Bahru has just been renovated and needs a full clean before they move back in.\n\n"
                ."It is a single-storey house with three rooms, a kitchen and two bathrooms. Dust everything, wipe the windows and fittings, mop the floors and clear the leftover plastic and boxes.\n\n"
                .'Cleaning supplies and lunch are provided. The fixed pay covers the whole house.'],
            [$employer2, 'Data entry for home business orders', JobCategory::DataEntryAdmin, 'W.P. Kuala Lumpur', 15, PayType::Hourly, 2, 3,
                "I sell home-cooked dinner boxes and need about 800 past orders typed from my order books into a Google Sheet.\n\n"
                ."Each row needs the date, customer, items and total. Meet me once in Kuala Lumpur to collect the books, then work from home and send the sheet back each evening. Expect about 4 to 5 hours of work a day.\n\n"
                .'You need your own laptop and should type quickly and carefully.'],
            [$employer2, 'Wedding card and signage design', JobCategory::DesignDigital, 'Seremban', 450, PayType::Fixed, 1, 10,
                "My sister is getting married in Seremban and we need a wedding card and matching signs for the hall.\n\n"
                ."The card is A5, two sides, in Malay. The signs are a welcome board, a table plan and a photo corner sign. Please show me two card ideas first, then we pick one and you finish the rest in the same style.\n\n"
                .'Send the final files as PDF and PNG, ready to print. Please mention a few past designs when you apply.'],
            [$employer2, 'Dinner box delivery rider, evening shift', JobCategory::Delivery, 'Petaling', 12, PayType::Hourly, 8, 6,
                "I cook and sell dinner boxes from home in Petaling Jaya and need a rider from 6 PM to 10 PM.\n\n"
                ."You need your own motorcycle, a valid licence and a phone with mobile data. I will give you a delivery bag and RM 10 a night for fuel on top of the hourly pay.\n\n"
                .'Most customers are within 5 km of my house.'],
            [$employer, 'Promoter for kopi tasting booth', JobCategory::Event, 'Petaling', 150, PayType::Daily, 12, 3,
                "Our kopitiam has a booth at a local food fair in a shopping mall in Petaling Jaya, and we need a promoter for all three days.\n\n"
                ."You will greet shoppers, hand out kopi samples, explain our products and help with sales. We show you everything on the first morning. Work is from 10 AM to 8 PM with two breaks.\n\n"
                .'You should be confident speaking Malay and English. An apron and lunch are provided.'],
        ];

        $jobs = [];
        foreach ($open as [$owner, $title, $category, $district, $pay, $payType, $startsIn, $days, $description]) {
            $jobs[$title] = $this->job($owner, $title, $category, $district, $pay, $payType, $startsIn, $days, $description);
        }

        // Factory applications are three days old, so a job with applicants was posted before that.
        $jobs['Event crew for wedding reception']->forceFill(['created_at' => now()->subDays(4)])->save();

        // Two applicants waiting for a decision on one open job.
        $applicants = [
            [$worker, 'I have worked at weddings before as event crew, so I know the setup and serving routine. I can work the full day.'],
            [$worker2, 'I helped at three kenduri this year, mostly setting up and serving food. I have my own transport to the dewan.'],
        ];
        foreach ($applicants as [$applicant, $message]) {
            Application::factory()->for($jobs['Event crew for wedding reception'])->for($applicant, 'worker')->create([
                'message' => $message,
            ]);
        }

        // In progress: one Finish job click was answered Not finished, and the worker has clicked again.
        $poster = $this->job($employer, 'Poster design for kopitiam promotion', JobCategory::DesignDigital, 'Jasin', 180, PayType::Fixed, -2, 7,
            "We need an A3 poster for our new breakfast set promotion, to put up at the shop and post on Facebook.\n\n"
            ."It should show three breakfast sets with photos and prices, our logo, opening hours and address. We will send the photos and menu details after you are accepted.\n\n"
            .'Please send the poster as PDF and PNG.', postedDaysAgo: 4);
        $contract = Application::factory()->accepted()->for($poster)->for($worker, 'worker')->create([
            'message' => 'I am a graphic design student and have made posters for my college club and a local bakery. I can send the first draft within two days.',
        ]);
        $first = Submission::factory()->for($contract)->create([
            'note' => 'First draft of the poster, A3 size. Let me know what you would like to change.',
            'status' => SubmissionStatus::ChangesRequested,
            'return_reason' => Reason::NotAsDescribed,
            'submitted_at' => now()->subDay(),
        ]);
        $feedback = new Comment(['body' => 'Please make the price bigger and use our logo colours.', 'submission_id' => $first->id]);
        $feedback->application_id = $contract->id;
        $feedback->user_id = $employer->id;
        $feedback->save();
        // The worker answers that comment directly, so the thread shows a reply.
        $reply = new Comment([
            'body' => 'Done. The price is bigger now and I used your logo colours. It is in the second draft.',
            'submission_id' => $first->id,
            'parent_id' => $feedback->id,
        ]);
        $reply->application_id = $contract->id;
        $reply->user_id = $worker->id;
        $reply->save();
        Submission::factory()->for($contract)->create(['note' => 'Second draft with the bigger prices and your logo colours.']);
        $contract->forceFill(['worker_finished_at' => now()])->save();

        // Completed and ready for feedback from both sides. The job was on the
        // last full weekend, so it is already over on whichever day this runs.
        $sunday = today()->previous(Carbon::SUNDAY);
        $saturday = $sunday->copy()->subDay();
        $startsIn = (int) today()->diffInDays($saturday);
        $barista = $this->job($employer2, 'Weekend barista for family event', JobCategory::FoodAndBeverage, 'Melaka Tengah', 90, PayType::Daily, $startsIn, 2,
            "My family is holding an engagement weekend at my aunt's house in Melaka Tengah, and I need someone to run the coffee corner on Saturday and Sunday.\n\n"
            ."You will make espresso drinks for about 60 guests and keep the counter clean. We rent the machine and buy the beans. Work is from 9 AM to 5 PM.\n\n"
            .'You should already know how to pull a shot and steam milk.', postedDaysAgo: 7 - $startsIn);
        $done = Application::factory()->completed()->for($barista)->for($worker, 'worker')->create([
            'message' => 'I worked as a barista at a cafe in Ayer Keroh for six months and can make all the usual espresso drinks. I am free both days.',
            'applied_at' => $saturday->copy()->subDays(5)->setTime(10, 0),
            'accepted_at' => $saturday->copy()->subDays(4)->setTime(9, 0),
            'worker_finished_at' => $sunday->copy()->setTime(17, 30),
            'employer_finished_at' => $sunday->copy()->setTime(18, 0),
            'completed_at' => $sunday->copy()->setTime(18, 0),
            'approved_at' => $sunday->copy()->setTime(18, 0),
        ]);
        Submission::factory()->for($done)->create([
            'note' => 'Served coffee from 9 AM to 5 PM on both days. The machine is cleaned and the leftover beans are in the kitchen.',
            'status' => SubmissionStatus::Approved,
            'submitted_at' => $done->worker_finished_at,
        ]);

        // A closed job whose pending applicant was cancelled.
        $closed = $this->job($employer, 'Flyer distribution', JobCategory::Other, 'Jasin', 60, PayType::Daily, 2, 1,
            "Hand out 1,000 flyers for our kopitiam around Jasin town, the bus station and the UiTM area.\n\n"
            .'Work is from 9 AM to 3 PM. Flyers and a cap are provided.', postedDaysAgo: 4);
        $closed->closeListing(Reason::NoLongerNeeded);
        Application::factory()->for($closed)->for($worker2, 'worker')->create([
            'message' => 'I live in Jasin and can cover the town centre and the UiTM area on my motorcycle.',
            'stage' => ApplicationStage::Cancelled,
            'ended_at' => now(),
            'end_reason' => Reason::JobClosed,
        ]);
    }

    private function job(User $owner, string $title, JobCategory $category, string $district, float $pay, PayType $payType, int $startsIn, int $days, string $description, int $postedDaysAgo = 0): Job
    {
        $start = now()->addDays($startsIn)->startOfDay();

        return Job::factory()->for($owner, 'employer')->create([
            'title' => $title,
            'category' => $category,
            'location_id' => Location::where('district', $district)->value('id'),
            'description' => $description,
            'pay_rate' => $pay,
            'pay_type' => $payType,
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays($days - 1)->toDateString(),
            'created_at' => now()->subDays($postedDaysAgo),
        ]);
    }
}
